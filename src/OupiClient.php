<?php

declare(strict_types=1);

namespace Oupi\SDK;

use Generator;

/**
 * OUPI API Client - Unified access to 40+ AI models.
 *
 * @example
 * $client = new OupiClient('your-api-token');
 *
 * // Chat completion (OpenAI-compatible)
 * $response = $client->chat()->create('gpt-4o-mini', [
 *     ['role' => 'user', 'content' => 'Hello!']
 * ]);
 * echo $response['choices'][0]['message']['content'];
 *
 * // Streaming
 * foreach ($client->chat()->stream('claude-sonnet-4-5-20250929', $messages) as $chunk) {
 *     echo $chunk;
 *     flush();
 * }
 */
class OupiClient
{
    private HttpClient $http;

    public function __construct(
        string $apiKey,
        ?string $baseUrl = null,
        int $timeout = 60,
        int $maxRetries = 3,
    ) {
        $this->http = new HttpClient($apiKey, $baseUrl, $timeout, $maxRetries);
    }

    // ═══════════════════════════════════════════════════════
    // CHAT
    // ═══════════════════════════════════════════════════════

    public function chat(): ChatResource
    {
        return new ChatResource($this->http);
    }

    // ═══════════════════════════════════════════════════════
    // WRITER
    // ═══════════════════════════════════════════════════════

    public function writer(): WriterResource
    {
        return new WriterResource($this->http);
    }

    // ═══════════════════════════════════════════════════════
    // IMAGES
    // ═══════════════════════════════════════════════════════

    public function images(): ImagesResource
    {
        return new ImagesResource($this->http);
    }

    // ═══════════════════════════════════════════════════════
    // DOCUMENTS
    // ═══════════════════════════════════════════════════════

    public function documents(): DocumentsResource
    {
        return new DocumentsResource($this->http);
    }

    // ═══════════════════════════════════════════════════════
    // RAG
    // ═══════════════════════════════════════════════════════

    public function rag(): RAGResource
    {
        return new RAGResource($this->http);
    }

    // ═══════════════════════════════════════════════════════
    // WORKFLOWS
    // ═══════════════════════════════════════════════════════

    public function workflows(): WorkflowsResource
    {
        return new WorkflowsResource($this->http);
    }

    // ═══════════════════════════════════════════════════════
    // MCP
    // ═══════════════════════════════════════════════════════

    public function mcp(): MCPResource
    {
        return new MCPResource($this->http);
    }

    // ═══════════════════════════════════════════════════════
    // ACCOUNT
    // ═══════════════════════════════════════════════════════

    public function account(): AccountResource
    {
        return new AccountResource($this->http);
    }
}

// ═══════════════════════════════════════════════════════
// RESOURCE CLASSES
// ═══════════════════════════════════════════════════════

class ChatResource
{
    public function __construct(private HttpClient $http) {}

    /**
     * Create chat completion (OpenAI-compatible).
     */
    public function create(string $model, array $messages, array $options = []): array
    {
        $payload = array_merge([
            'model'    => $model,
            'messages' => $messages,
            'stream'   => false,
        ], $options);

        if (isset($options['system'])) {
            array_unshift($payload['messages'], ['role' => 'system', 'content' => $options['system']]);
            unset($payload['system']);
        }

        return $this->http->post('/ai/chat', $payload);
    }

    /**
     * Stream chat completion. Yields text chunks.
     *
     * @return Generator<string>
     */
    public function stream(string $model, array $messages, array $options = []): Generator
    {
        $payload = array_merge([
            'model'    => $model,
            'messages' => $messages,
            'stream'   => true,
        ], $options);

        return $this->http->stream('/ai/chat', $payload);
    }

    public function newConversation(string $categoryId = '1'): array
    {
        return $this->http->post('/aichat/new-chat', ['category_id' => $categoryId]);
    }

    public function sendMessage(string $converId, string $prompt, string $categoryId = '1'): array
    {
        return $this->http->post('/aichat/chat/chat-send', [
            'conver_id'   => $converId,
            'prompt'      => $prompt,
            'category_id' => $categoryId,
        ]);
    }

    public function recent(): array { return $this->http->get('/aichat/recent-chats'); }
    public function history(string $slug): array { return $this->http->get("/aichat/history/{$slug}"); }
    public function deleteConversation(string $converId): array { return $this->http->delete('/aichat/history', ['conver_id' => $converId]); }
    public function renameConversation(string $converId, string $title): array { return $this->http->patch('/aichat/history', ['conver_id' => $converId, 'title' => $title]); }
}

class WriterResource
{
    public function __construct(private HttpClient $http) {}

    public function templates(): array { return $this->http->get('/aiwriter/openai-list'); }
    public function template(string $slug): array { return $this->http->get("/aiwriter/generator/{$slug}"); }

    public function generate(string $templateSlug, array $fields, array $options = []): array
    {
        $payload = array_merge([
            'openai_id'      => $templateSlug,
            'language'        => $options['language'] ?? 'fr',
            'maximum_length'  => $options['max_tokens'] ?? 2000,
            'creativity'      => $options['creativity'] ?? 0.7,
        ], $fields);

        if (isset($options['model'])) $payload['model'] = $options['model'];

        return $this->http->post('/aiwriter/generate', $payload);
    }

    /**
     * @return Generator<string>
     */
    public function generateStream(string $templateSlug, array $fields, array $options = []): Generator
    {
        $payload = array_merge([
            'openai_id'      => $templateSlug,
            'language'        => $options['language'] ?? 'fr',
            'maximum_length'  => $options['max_tokens'] ?? 2000,
            'creativity'      => $options['creativity'] ?? 0.7,
        ], $fields);

        return $this->http->stream('/aiwriter/generate-output', $payload);
    }
}

class ImagesResource
{
    public function __construct(private HttpClient $http) {}

    public function models(): array { return $this->http->get('/aiimage/versions'); }
    public function checkAvailability(): array { return $this->http->get('/aiimage/check-availability'); }

    public function generate(string $prompt, array $options = []): array
    {
        return $this->http->post('/aiimage/generate-image', array_merge([
            'prompt'  => $prompt,
            'model'   => 'dall-e-3',
            'size'    => '1024x1024',
            'quality' => 'standard',
            'n'       => 1,
        ], $options));
    }
}

class DocumentsResource
{
    public function __construct(private HttpClient $http) {}

    public function list(int $page = 1): array { return $this->http->get('/documents', ['page' => $page]); }
    public function get(string $id): array { return $this->http->get("/documents/{$id}"); }
    public function create(string $title, string $content): array { return $this->http->post('/documents', compact('title', 'content')); }
    public function update(string $id, array $data): array { return $this->http->put("/documents/{$id}", $data); }
    public function delete(string $id): array { return $this->http->delete("/documents/{$id}"); }
}

class RAGResource
{
    public function __construct(private HttpClient $http) {}

    public function knowledgeBases(): array { return $this->http->get('/rag/knowledge-bases'); }
    public function createKnowledgeBase(string $name): array { return $this->http->post('/rag/knowledge-bases', compact('name')); }
    public function search(string $kbId, string $query, int $topK = 5): array
    {
        return $this->http->post("/rag/knowledge-bases/{$kbId}/search", ['query' => $query, 'top_k' => $topK]);
    }
}

class WorkflowsResource
{
    public function __construct(private HttpClient $http) {}

    public function list(): array { return $this->http->get('/workflows'); }
    public function get(string $id): array { return $this->http->get("/workflows/{$id}"); }
    public function create(string $name, array $steps): array { return $this->http->post('/workflows', compact('name', 'steps')); }
    public function execute(string $id, array $inputs = []): array { return $this->http->post("/workflows/{$id}/execute", compact('inputs')); }
    public function runStatus(string $workflowId, string $runId): array { return $this->http->get("/workflows/{$workflowId}/runs/{$runId}"); }
}

class MCPResource
{
    public function __construct(private HttpClient $http) {}

    public function servers(): array { return $this->http->get('/mcp/servers'); }
    public function serverTools(string $serverId): array { return $this->http->get("/mcp/servers/{$serverId}/tools"); }
    public function executeTool(string $serverId, string $toolName, array $arguments = []): array
    {
        return $this->http->post("/mcp/servers/{$serverId}/tools/{$toolName}", compact('arguments'));
    }
}

class AccountResource
{
    public function __construct(private HttpClient $http) {}

    public function me(): array { return $this->http->get('/subscription/me'); }
    public function usage(): array { return $this->http->get('/subscription/usage'); }
    public function credits(): array { return $this->http->get('/subscription/billing/credits'); }
    public function subscription(): array { return $this->http->get('/subscription/current'); }
    public function models(): array { return $this->http->get('/models'); }
    public function appSettings(): array { return $this->http->get('/settings/app'); }
}
