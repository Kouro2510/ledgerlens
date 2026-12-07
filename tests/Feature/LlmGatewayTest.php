<?php

namespace Tests\Feature;

use App\Models\LlmCall;
use App\Services\Llm\LlmException;
use App\Services\Llm\LlmGateway;
use App\Services\Llm\Sensitivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LlmGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = [['role' => 'user', 'content' => 'How many days of annual leave do employees get?']];

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([
            'ollama:11434/api/chat' => Http::response(['message' => ['content' => 'local answer'], 'prompt_eval_count' => 40, 'eval_count' => 8]),
            'api.example.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'external answer']]],
                'usage' => ['prompt_tokens' => 30, 'completion_tokens' => 6],
            ]),
        ]);
    }

    private function enableExternal(): void
    {
        config(['llm.external' => ['enabled' => true, 'base_url' => 'https://api.example.test/v1', 'api_key' => 'test-key',
            'model' => 'hosted-model', 'timeout' => 10]]);
    }

    public function test_everything_stays_local_when_no_external_model_is_configured(): void
    {
        $response = app(LlmGateway::class)->chat('test', Sensitivity::Public, self::MESSAGE);

        $this->assertSame('local', $response->provider);
        $this->assertSame('external_disabled', LlmCall::sole()->route_reason);
    }

    public function test_only_public_text_without_identifiers_may_leave(): void
    {
        $this->enableExternal();
        $gateway = app(LlmGateway::class);

        $this->assertTrue($gateway->decide(Sensitivity::Public, [])->external);
        $this->assertFalse($gateway->decide(Sensitivity::Internal, [])->external);
        $this->assertFalse($gateway->decide(Sensitivity::Confidential, [])->external);
        $this->assertFalse($gateway->decide(Sensitivity::Public, ['email' => 1])->external);
    }

    public function test_public_clean_text_is_sent_to_the_external_model_and_logged(): void
    {
        $this->enableExternal();

        $response = app(LlmGateway::class)->chat('document_qa', Sensitivity::Public, self::MESSAGE);

        $this->assertSame('external answer', $response->content);
        $call = LlmCall::sole();
        $this->assertSame(['external', 'hosted-model', 'public_and_clean', 30, 6, 'ok'],
            [$call->provider, $call->model, $call->route_reason, $call->prompt_tokens, $call->completion_tokens, $call->status]);
    }

    public function test_confidential_text_never_reaches_the_external_model(): void
    {
        $this->enableExternal();

        $response = app(LlmGateway::class)->chat('invoice_extraction', Sensitivity::Confidential, self::MESSAGE);

        $this->assertSame('local', $response->provider);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.example.test'));
        $this->assertSame('sensitivity_confidential', LlmCall::sole()->route_reason);
    }

    public function test_public_text_with_an_identifier_stays_local_and_the_finding_is_logged_without_the_value(): void
    {
        $this->enableExternal();

        app(LlmGateway::class)->chat('document_qa', Sensitivity::Public,
            [['role' => 'user', 'content' => 'Who is hoa.tran@example.com?']]);

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.example.test'));
        $call = LlmCall::sole();
        $this->assertSame('identifiers_detected', $call->route_reason);
        $this->assertSame(['email' => 1], $call->pii_findings);
        $this->assertStringNotContainsString('hoa.tran', json_encode($call->getAttributes()));
    }

    public function test_a_failed_call_is_logged_and_rethrown(): void
    {
        config(['llm.ollama.base_url' => 'http://down:11434']);
        Http::fake(['down:11434/*' => Http::response(['error' => 'model not found'], 404)]);

        try {
            app(LlmGateway::class)->chat('test', Sensitivity::Internal, self::MESSAGE);
            $this->fail('Expected an LlmException.');
        } catch (LlmException $e) {
            $this->assertStringContainsString('model not found', $e->getMessage());
        }

        $this->assertSame('failed', LlmCall::sole()->status);
    }
}
