<?php

use Illuminate\Support\Facades\Artisan;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Schema\ArraySchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;
use Prism\Vertex\Enums\Vertex;

// ── Helpers ──────────────────────────────────────────────────────────────────

$simpleSchema = fn () => new ObjectSchema(
    name: 'answer',
    description: 'A short answer',
    properties: [new StringSchema('answer', 'The answer')],
    requiredFields: ['answer']
);

// ── Tests ────────────────────────────────────────────────────────────────────

Artisan::command('vertex:test', function () use ($simpleSchema) {
    $pass = 0;
    $fail = 0;
    $skip = 0;

    $run = function (string $label, callable $fn) use (&$pass, &$fail) {
        $this->line('');
        $this->line("── {$label}");
        try {
            $result = $fn();
            $this->line("   {$result}");
            $this->info('   PASS');
            $pass++;
        } catch (Throwable $e) {
            $this->error('   FAIL: '.$e->getMessage());
            $fail++;
        }
    };

    // ── GEMINI ───────────────────────────────────────────────────────────────
    $this->line('');
    $this->comment('■ GEMINI (generateContent / predict)');

    $run('Text — gemini-2.0-flash', function () {
        $r = Prism::text()
            ->using(Vertex::Gemini, 'gemini-2.0-flash')
            ->withPrompt('In one sentence, what is the capital of France?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — gemini-2.0-flash', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::Gemini, 'gemini-2.0-flash')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 2+2? Answer in JSON.')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    $run('Structured (array) — gemini-2.0-flash', function () {
        $schema = new ObjectSchema(
            name: 'languages',
            description: 'Top programming languages',
            properties: [
                new ArraySchema(
                    'languages',
                    'List of languages',
                    items: new ObjectSchema(
                        name: 'language',
                        description: 'A language',
                        properties: [
                            new StringSchema('name', 'Language name'),
                            new StringSchema('reason', 'Why popular'),
                        ],
                        requiredFields: ['name', 'reason']
                    )
                ),
            ],
            requiredFields: ['languages']
        );

        $r = Prism::structured()
            ->using(Vertex::Gemini, 'gemini-2.0-flash')
            ->withSchema($schema)
            ->withPrompt('List the top 2 programming languages')
            ->asStructured();

        $names = array_column($r->structured['languages'] ?? [], 'name');

        return 'languages='.implode(', ', $names);
    });

    $run('Embeddings — text-embedding-005', function () {
        $r = Prism::embeddings()
            ->using(Vertex::Gemini, 'text-embedding-005')
            ->fromInput('The sky is blue')
            ->asEmbeddings();

        $dims = count($r->embeddings[0]->embedding ?? []);

        return "dimensions={$dims}";
    });

    // ── ANTHROPIC ─────────────────────────────────────────────────────────────
    $this->line('');
    $this->comment('■ ANTHROPIC (rawPredict — requires billing enabled in Model Garden)');

    $run('Text — claude-3-5-haiku@20241022', function () {
        $r = Prism::text()
            ->using(Vertex::Anthropic, 'claude-3-5-haiku@20241022')
            ->withPrompt('In one sentence, what is the capital of Germany?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — claude-3-5-haiku@20241022', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::Anthropic, 'claude-3-5-haiku@20241022')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 3+3?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── MISTRAL (rawPredict) ──────────────────────────────────────────────────
    $this->line('');
    $this->comment('■ MISTRAL (rawPredict)');

    $run('Text — mistral-small-2503', function () {
        $r = Prism::text()
            ->using(Vertex::Mistral, 'mistral-small-2503')
            ->withPrompt('In one sentence, what is the capital of Italy?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — mistral-small-2503', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::Mistral, 'mistral-small-2503')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 4+4?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── META (chatCompletions) ────────────────────────────────────────────────
    $this->line('');
    $this->comment('■ META / LLAMA (chatCompletions)');

    $run('Text — llama-4-scout-17b-16e-instruct-maas', function () {
        $r = Prism::text()
            ->using(Vertex::Meta, 'llama-4-scout-17b-16e-instruct-maas')
            ->withPrompt('In one sentence, what is the capital of Spain?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — llama-4-scout-17b-16e-instruct-maas', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::Meta, 'llama-4-scout-17b-16e-instruct-maas')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 5+5?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── DEEPSEEK (chatCompletions) ────────────────────────────────────────────
    $this->line('');
    $this->comment('■ DEEPSEEK (chatCompletions)');

    $run('Text — deepseek-v3-0324-maas', function () {
        $r = Prism::text()
            ->using(Vertex::DeepSeek, 'deepseek-v3-0324-maas')
            ->withPrompt('In one sentence, what is the capital of Japan?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — deepseek-v3-0324-maas', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::DeepSeek, 'deepseek-v3-0324-maas')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 6+6?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── AI21 (rawPredict) ─────────────────────────────────────────────────────
    $this->line('');
    $this->comment('■ AI21 / JAMBA (rawPredict)');

    $run('Text — jamba-1.5-mini@001', function () {
        $r = Prism::text()
            ->using(Vertex::AI21, 'jamba-1.5-mini@001')
            ->withPrompt('In one sentence, what is the capital of Canada?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — jamba-1.5-mini@001', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::AI21, 'jamba-1.5-mini@001')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 7+7?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── QWEN (chatCompletions) ────────────────────────────────────────────────
    $this->line('');
    $this->comment('■ QWEN (chatCompletions)');

    $run('Text — qwen2.5-72b-instruct-maas', function () {
        $r = Prism::text()
            ->using(Vertex::Qwen, 'qwen2.5-72b-instruct-maas')
            ->withPrompt('In one sentence, what is the capital of Brazil?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — qwen2.5-72b-instruct-maas', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::Qwen, 'qwen2.5-72b-instruct-maas')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 8+8?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── KIMI (chatCompletions) ────────────────────────────────────────────────
    $this->line('');
    $this->comment('■ KIMI / MOONSHOT (chatCompletions)');

    $run('Text — kimi-k2-0711-maas', function () {
        $r = Prism::text()
            ->using(Vertex::Kimi, 'kimi-k2-0711-maas')
            ->withPrompt('In one sentence, what is the capital of Australia?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — kimi-k2-0711-maas', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::Kimi, 'kimi-k2-0711-maas')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 9+9?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── MINIMAX (chatCompletions) ─────────────────────────────────────────────
    $this->line('');
    $this->comment('■ MINIMAX (chatCompletions)');

    $run('Text — minimax-m1-40k-0709-maas', function () {
        $r = Prism::text()
            ->using(Vertex::MiniMax, 'minimax-m1-40k-0709-maas')
            ->withPrompt('In one sentence, what is the capital of India?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — minimax-m1-40k-0709-maas', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::MiniMax, 'minimax-m1-40k-0709-maas')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 10+10?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── OPENAI-OSS (chatCompletions) ──────────────────────────────────────────
    $this->line('');
    $this->comment('■ OPENAI-OSS (chatCompletions)');

    $run('Text — gpt-oss-4o-mini-maas', function () {
        $r = Prism::text()
            ->using(Vertex::OpenAI, 'gpt-oss-4o-mini-maas')
            ->withPrompt('In one sentence, what is the capital of Mexico?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — gpt-oss-4o-mini-maas', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::OpenAI, 'gpt-oss-4o-mini-maas')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 11+11?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── ZAI / GLM (chatCompletions) ───────────────────────────────────────────
    $this->line('');
    $this->comment('■ ZAI / GLM (chatCompletions)');

    $run('Text — glm-4-plus-maas', function () {
        $r = Prism::text()
            ->using(Vertex::ZAI, 'glm-4-plus-maas')
            ->withPrompt('In one sentence, what is the capital of South Korea?')
            ->asText();

        return "text={$r->text} | in={$r->usage->promptTokens} out={$r->usage->completionTokens}";
    });

    $run('Structured — glm-4-plus-maas', function () use ($simpleSchema) {
        $r = Prism::structured()
            ->using(Vertex::ZAI, 'glm-4-plus-maas')
            ->withSchema($simpleSchema())
            ->withPrompt('What is 12+12?')
            ->asStructured();

        return 'structured='.json_encode($r->structured);
    });

    // ── Summary ───────────────────────────────────────────────────────────────
    $this->line('');
    $this->line('────────────────────────────────────');
    $this->info("PASSED: {$pass}");
    if ($fail > 0) {
        $this->error("FAILED: {$fail}");
    }
    $this->line('────────────────────────────────────');
})->purpose('Test all Vertex AI providers with real credentials');
