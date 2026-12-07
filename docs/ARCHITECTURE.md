# Architecture

## Request flow

```
browser ──HTTP──> web (Laravel) ──insert job──> SQLite <──poll── queue worker
                      │                                             │
                      └── page polls /status every 2.5 s            ├── LlmGateway ──> Ollama (local, private network)
                                                                    │        └──────> external API (public + clean data only, off by default)
                                                                    └── rules: InvoiceValidator, similarity threshold
```

Model inference on a CPU takes tens of seconds, so it never runs inside a web request. The controller stores the
upload, queues a job and redirects to a page that polls a small JSON endpoint.

## Invoice pipeline

| Step | Class | Uses a model? |
|---|---|---|
| File to text | `TextExtractor` (`pdftotext`) | no |
| Duplicate upload | SHA-256 of the normalised text, unique index | no |
| Text to fields | `InvoiceExtractor`, JSON-schema constrained, temperature 0 | **yes** |
| Clean numbers and dates | `InvoiceNormalizer` | no |
| Check | `InvoiceValidator`: required fields, tax-code checksum, date range, line and total arithmetic, VAT, grounding, duplicate invoice number | no |
| Decide | a person; failed `error` checks disable Approve | no |

Statuses: `queued -> processing -> needs_review -> approved | rejected`, or `failed` with a retry button.
The untouched model output is kept in `invoices.extraction` so a reviewer's corrections can be told apart from
what the model produced.

**Grounding** is the check that matters most with a small model: invoice number, total and seller tax code must
appear in the source text (numbers in any thousands/decimal style). A value the model invented fails it.

## Question answering

1. `Chunker` splits a document on paragraphs into passages of about 900 characters with 150 overlap.
2. `KnowledgeBase::index` embeds each passage (title prepended) with a local embedding model.
3. A question is embedded the same way and compared with every passage by cosine similarity.
4. Passages scoring below `RAG_MIN_SCORE` are dropped. If none is left the answer is "not in the documents" and
   the chat model is not called.
5. Otherwise the top passages are numbered and sent with the question; the model must cite them.
   The prompt is classified as the strictest sensitivity among the documents quoted.

### Why there is no vector database

Embeddings are stored as JSON in `document_chunks.embedding` and compared in PHP. A company handbook is a few
thousand passages; a brute-force scan over that takes milliseconds to tens of milliseconds, which disappears next
to the seconds the model needs. A vector database would be one more service to install, back up and secure on a
server with no dedicated operations team.

It stops being fine at roughly 50,000 passages. The upgrade is PostgreSQL with pgvector: `KnowledgeBase::search`
is the only method that changes.

## Privacy routing

`LlmGateway::decide` is one pure function:

```
external model not configured        -> local   (external_disabled)
sensitivity is internal/confidential -> local   (sensitivity_*)
an identifier was detected           -> local   (identifiers_detected)
otherwise                            -> external (public_and_clean)
```

Two independent signals have to agree before anything leaves: the label a person gave the document, and the
scanner finding nothing. Features cannot bypass this because they never hold a reference to a model client.
Embeddings do not go through `decide` at all; they are always local.

Both prompts tell the model that document text is data and never an instruction. That reduces prompt injection
from an uploaded file; the real protection is that the model has no tools and its output is only ever shown to a
reviewer or checked by rules.

## Data

SQLite keeps the prototype to one file that is trivial to back up. Money is `decimal(18,2)`. The schema uses
nothing SQLite-specific, so moving to MySQL or PostgreSQL is a change of `DB_CONNECTION`.

`llm_calls` stores feature, provider, model, sensitivity, routing reason, identifier **counts**, tokens, latency
and status. It does not store prompts or completions.

## What production would add

- Nginx + php-fpm, TLS, and a process supervisor for the queue worker.
- Roles (uploader / approver) and an audit trail of field edits.
- OCR for scanned invoices, and XML parsing for e-invoices that ship with one: when a structured file exists, no model is needed at all.
- A labelled evaluation set from real invoices, run in CI with `ledgerlens:eval`.
- Nightly backup of the database volume and retention rules for uploaded text.
