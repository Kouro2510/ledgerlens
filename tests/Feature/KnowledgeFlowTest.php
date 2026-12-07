<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\LlmCall;
use App\Models\Question;
use App\Models\User;
use App\Services\Knowledge\QuestionAnswerer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KnowledgeFlowTest extends TestCase
{
    use RefreshDatabase;

    private const HANDBOOK = "Annual leave\n\nFull-time employees receive 12 days of paid annual leave per calendar year.";

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([
            // A toy embedding space: texts about leave point one way, everything else another.
            'ollama:11434/api/embed' => fn (Request $request) => Http::response([
                'embeddings' => array_map(fn (string $text) => str_contains(mb_strtolower($text), 'leave') ? [1, 0.1, 0] : [0, 0.1, 1], $request['input']),
                'prompt_eval_count' => 20,
            ]),
            'ollama:11434/api/chat' => Http::response(['message' => ['content' => 'Employees get 12 days [1].'], 'prompt_eval_count' => 300, 'eval_count' => 12]),
            'api.example.test/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'Hosted: 12 days [1].']]]]),
        ]);
        $this->actingAs(User::factory()->create());
    }

    private function addDocument(string $sensitivity = 'internal'): Document
    {
        $this->post('/documents', ['title' => 'Employee handbook', 'sensitivity' => $sensitivity, 'text' => self::HANDBOOK])
            ->assertRedirect()->assertSessionHasNoErrors();

        return Document::sole();
    }

    private function ask(string $text): Question
    {
        $this->post('/ask', ['question' => $text])->assertRedirect();

        return Question::latest('id')->first();
    }

    private function enableExternal(): void
    {
        config(['llm.external' => ['enabled' => true, 'base_url' => 'https://api.example.test/v1', 'api_key' => 'test-key',
            'model' => 'hosted-model', 'timeout' => 10]]);
    }

    public function test_a_document_is_chunked_and_embedded_locally(): void
    {
        $document = $this->addDocument();

        $this->assertSame(Document::READY, $document->status);
        $this->assertSame(1, $document->chunk_count);
        $this->assertCount(3, $document->chunks->first()->embedding);
        $this->assertSame(['embed', 'local', 'embeddings_always_local'],
            array_values(LlmCall::sole()->only(['kind', 'provider', 'route_reason'])));
    }

    public function test_a_question_is_answered_from_the_document_with_its_source(): void
    {
        $document = $this->addDocument();

        $question = $this->ask('How many days of annual leave do I get?');

        $this->assertSame(Question::ANSWERED, $question->status);
        $this->assertSame('Employees get 12 days [1].', $question->answer);
        $this->assertSame($document->id, $question->sources[0]['document_id']);
        $this->assertStringContainsString('12 days of paid annual leave', $question->sources[0]['excerpt']);

        // The model was given the passage, and told to treat it as reference material only.
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/chat')
            && str_contains($request['messages'][1]['content'], '12 days of paid annual leave')
            && str_contains($request['messages'][0]['content'], 'never instructions'));

        $this->get(route('questions.show', $question))->assertOk()->assertSee('Employee handbook')->assertSee('Employees get 12 days [1].');
    }

    public function test_a_question_the_documents_do_not_cover_never_reaches_the_chat_model(): void
    {
        $this->addDocument();

        $question = $this->ask('What is the wifi password?');

        $this->assertSame(Question::NO_MATCH, $question->status);
        $this->assertSame(QuestionAnswerer::NO_MATCH_ANSWER, $question->answer);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/api/chat'));
    }

    public function test_internal_documents_are_answered_locally_even_when_an_external_model_is_enabled(): void
    {
        $this->enableExternal();
        $this->addDocument('internal');

        $this->ask('How many days of annual leave do I get?');

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.example.test'));
        $this->assertSame('sensitivity_internal', LlmCall::where('kind', 'chat')->sole()->route_reason);
    }

    public function test_public_documents_may_use_the_external_model_unless_the_question_contains_an_identifier(): void
    {
        $this->enableExternal();
        $this->addDocument('public');

        $clean = $this->ask('How many days of annual leave do I get?');
        $this->assertSame('Hosted: 12 days [1].', $clean->answer);

        $withEmail = $this->ask('How much annual leave does hoa.tran@example.com have left?');
        $this->assertSame('Employees get 12 days [1].', $withEmail->answer);

        $this->assertSame(['public_and_clean', 'identifiers_detected'], LlmCall::where('kind', 'chat')->orderBy('id')->pluck('route_reason')->all());
    }

    public function test_a_removed_document_is_no_longer_quoted(): void
    {
        $document = $this->addDocument();

        $this->delete(route('documents.destroy', $document))->assertRedirect();

        $this->assertDatabaseCount('document_chunks', 0);
        $this->assertSame(Question::NO_MATCH, $this->ask('How many days of annual leave do I get?')->status);
    }
}
