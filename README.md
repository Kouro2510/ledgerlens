# LedgerLens

Invoice checking and document Q&A for a small company, running entirely on its own server.

A local language model reads the documents. Plain rules check the numbers. A person approves.
No invoice, customer name or policy text leaves the machine.

| | What it does | Where AI is used | Where it is not |
|---|---|---|---|
| **Invoices** | Upload a PDF or text invoice, get the fields, review, approve, export CSV | Reading messy text into fields | Arithmetic, tax-code checksum, duplicates, the approval decision |
| **Documents** | Upload policies, ask questions, get an answer with the passages it came from | Embeddings for search, wording the answer | Deciding whether there is anything to answer from |
| **AI usage** | Every model call: where it ran, why, tokens, time, and what it would have cost on a hosted API | - | - |

## Design decisions

1. **A model is used only where rules cannot do the job.** Turning a free-form invoice into fields needs a model.
   Checking that 20 x 85,000 = 1,700,000 does not, so `InvoiceValidator` is ordinary code with exact, explainable answers.
2. **The model is never trusted.** Its output is constrained to a JSON schema, normalised (`InvoiceNormalizer`),
   re-computed, and checked against the source text: a number or tax code that does not appear in the document is
   flagged as invented. Nothing is booked until a person approves, and failed checks block approval.
3. **One door to every model.** `LlmGateway` is the only class that talks to a model. It classifies each call
   (`public` / `internal` / `confidential`), scans the text for identifiers (tax codes, phone numbers, emails,
   bank accounts, ID numbers) and keeps everything local unless the data is public **and** clean **and** an external
   model has been switched on. Invoices are always `confidential`. Embeddings are always local.
4. **No answer is better than a made-up one.** If no passage is similar enough to the question, the chat model is
   not called at all and the user is told the documents do not cover it.
5. **Cost and privacy are visible.** Each call is logged with tokens, latency and routing reason. Prompts and
   answers are deliberately not stored in that log, so it does not become a second copy of confidential data.
6. **Boring infrastructure.** Laravel, Blade, SQLite, a database queue, no JavaScript build step, no vector
   database. One `docker compose up` on one server. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the
   trade-offs and the upgrade path.

## Run it with Docker

Requirements: Docker, about 6 GB of free RAM and 5 GB of disk for the models. No GPU needed.

```bash
cp .env.example .env
# put a key in .env: APP_KEY=base64:<output of the next line>
openssl rand -base64 32

docker compose up -d --build        # first start downloads the models (about 3 GB)
docker compose exec app php artisan ledgerlens:check
docker compose exec app php artisan ledgerlens:demo   # optional: queue the sample invoices and documents
```

Open http://localhost:8000 and sign in with `demo@ledgerlens.test` / `password`
(set `DEMO_EMAIL` and `DEMO_PASSWORD` in `.env` before the first start to change them).

On a CPU-only machine an invoice takes roughly 20-60 seconds. That is why extraction runs on a queue and the
page polls for the result.

## Run it without Docker

Requirements: PHP 8.4+ with `pdo_sqlite`, `mbstring`, `curl`, `fileinfo`; Composer; [Ollama](https://ollama.com);
`pdftotext` (poppler-utils) if you want PDF uploads.

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed

ollama pull qwen2.5:3b && ollama pull bge-m3

php artisan serve          # terminal 1
php artisan queue:work --timeout=900 --tries=1   # terminal 2
```

## Commands

| Command | Purpose |
|---|---|
| `php artisan ledgerlens:check` | Database, model server, models and `pdftotext` in one report |
| `php artisan ledgerlens:demo` | Queue the fictional sample invoices and policies in `database/samples` |
| `php artisan ledgerlens:eval` | Run extraction on labelled invoices and print field accuracy. Use it before changing the model or the prompt |
| `php artisan test` | 57 tests. The model server is faked, so they run anywhere in seconds |

Sample invoice 03 has a total that does not add up on purpose: the rules catch it and approval is blocked.

## Configuration

Everything is in `.env`; the defaults are in `config/llm.php`.

| Setting | Default | Meaning |
|---|---|---|
| `OLLAMA_CHAT_MODEL` | `qwen2.5:3b` | Model that reads invoices and words answers |
| `OLLAMA_EMBED_MODEL` | `bge-m3` | Multilingual embedding model (Vietnamese and English) |
| `LLM_EXTERNAL_ENABLED` | `false` | Allow an OpenAI-compatible hosted model for public, identifier-free text |
| `RAG_MIN_SCORE` | `0.45` | Similarity below which a question is answered "not in the documents" |
| `LLM_REF_PRICE_INPUT` / `_OUTPUT` | `0.15` / `0.60` | Hosted price per million tokens, for the comparison on the usage page |

Check the licence of the model you deploy. Some sizes of a model family are published for research use only;
pick a size whose licence allows commercial use before this handles real invoices.

## Known limits

- Scanned invoices (images without a text layer) are rejected with a clear message. OCR is the next step.
- One company, one role: every signed-in user can see and approve everything.
- `php artisan serve` is the web server in the container. For production, run php-fpm behind Nginx and
  terminate TLS there.
- Accuracy has only been measured on the three samples in the repository. `ledgerlens:eval --dir=` accepts a
  folder of your own labelled invoices; do that before trusting it with a new invoice layout.
- The identifier scanner is a set of regular expressions for Vietnamese formats. It is a safety net behind the
  sensitivity label, not a replacement for it.
