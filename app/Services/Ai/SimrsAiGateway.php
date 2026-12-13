<?php

namespace App\Services\Ai;

use App\Models\Simrs\AiInteractionLog;
use App\Models\Simrs\Patient;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\Http;
use Throwable;

class SimrsAiGateway
{
    public function __construct(private readonly AuditTrailService $audit) {}

    /**
     * Execute a privacy-safe AI JSON request with automatic PHI de-identification,
     * configurable provider (Ollama / Gemini / OpenAI / deterministic), and deterministic fallback.
     *
     * @param  array<string, mixed>  $context
     * @param  callable(array<string, mixed>): array<string, mixed>  $deterministicFallback
     * @return array{log_id: int, provider: string, model: string, status: string, latency_ms: int, data: array<string, mixed>, disclaimer: string}
     */
    public function completeJson(
        string $module,
        string $systemPrompt,
        array $context,
        callable $deterministicFallback,
        ?User $actor = null,
        ?Patient $patient = null,
        ?int $visitId = null,
    ): array {
        $start = microtime(true);
        $deidentifiedContext = config('ai.require_deidentification', true)
            ? PhiDeidentifier::deidentifyArray($context, $patient)
            : $context;

        $provider = config('ai.enabled', true) ? strtolower((string) config('ai.provider', 'deterministic')) : 'deterministic';
        $modelName = $this->resolveModelName($provider);
        $promptJson = (string) json_encode($deidentifiedContext, JSON_UNESCAPED_UNICODE);
        $promptHash = hash('sha256', $systemPrompt.'|'.$promptJson);

        $output = null;
        $status = 'FALLBACK';
        $errorMessage = null;

        if ($provider !== 'deterministic') {
            try {
                $output = match ($provider) {
                    'ollama' => $this->callOllama($systemPrompt, $promptJson),
                    'gemini' => $this->callGemini($systemPrompt, $promptJson),
                    'openai' => $this->callOpenAi($systemPrompt, $promptJson),
                    default => null,
                };
                if (is_array($output) && $output !== []) {
                    $status = 'SUCCESS';
                }
            } catch (Throwable $e) {
                $errorMessage = mb_substr($e->getMessage(), 0, 240);
                $output = null;
            }
        }

        if (! is_array($output) || $output === []) {
            $output = $deterministicFallback($deidentifiedContext);
            if ($provider === 'deterministic') {
                $status = 'SUCCESS';
                $modelName = 'simrs-clinical-rules-v1';
            }
        }

        $latencyMs = (int) max(1, round((microtime(true) - $start) * 1000));
        $confidence = isset($output['confidence']) ? (float) $output['confidence'] : 0.85;

        $log = AiInteractionLog::create([
            'user_id' => $actor?->id,
            'module' => $module,
            'provider' => $status === 'FALLBACK' ? 'deterministic_fallback' : $provider,
            'model_name' => $modelName,
            'visit_id' => $visitId,
            'phi_deidentified' => true,
            'prompt_hash' => $promptHash,
            'input_summary' => ['keys' => array_keys($deidentifiedContext)],
            'output_json' => $output,
            'confidence_score' => min(1.0, max(0.0, $confidence)),
            'latency_ms' => $latencyMs,
            'status' => $status,
            'error_message' => $errorMessage,
        ]);

        $this->audit->record(
            action: 'simrs.ai.invoked',
            module: 'ai_gateway',
            auditableType: AiInteractionLog::class,
            auditableId: $log->id,
            newValues: [
                'ai_module' => $module,
                'provider' => $log->provider,
                'status' => $status,
                'phi_deidentified' => true,
            ],
            actor: $actor
        );

        return [
            'log_id' => $log->id,
            'provider' => $log->provider,
            'model' => $log->model_name,
            'status' => $status,
            'latency_ms' => $latencyMs,
            'data' => $output,
            'disclaimer' => 'Saran AI (Human-in-the-Loop) — Wajib diverifikasi dan disahkan oleh tenaga kesehatan/koder berwenang.',
        ];
    }

    public function recordClinicianDecision(AiInteractionLog $log, string $decision, User $actor): AiInteractionLog
    {
        $normalized = strtoupper(trim($decision));
        if (! in_array($normalized, ['ACCEPTED', 'MODIFIED', 'REJECTED'], true)) {
            throw new DomainException('Keputusan klinisi harus ACCEPTED, MODIFIED, atau REJECTED.', 422);
        }

        $log->update(['clinician_decision' => $normalized]);

        $this->audit->record(
            action: 'simrs.ai.decision_recorded',
            module: 'ai_gateway',
            auditableType: AiInteractionLog::class,
            auditableId: $log->id,
            newValues: ['clinician_decision' => $normalized],
            actor: $actor
        );

        return $log->fresh();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function callOllama(string $systemPrompt, string $promptJson): ?array
    {
        $baseUrl = (string) config('ai.ollama.base_url');
        $model = (string) config('ai.ollama.model', 'qwen2.5:7b');
        $resp = Http::timeout((int) config('ai.timeout', 15))
            ->post("{$baseUrl}/api/chat", [
                'model' => $model,
                'stream' => false,
                'format' => 'json',
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt.' Jawab HANYA dalam JSON valid berbahasa Indonesia.'],
                    ['role' => 'user', 'content' => $promptJson],
                ],
            ]);

        if (! $resp->successful()) {
            throw new DomainException("Ollama HTTP {$resp->status()}");
        }

        $content = (string) ($resp->json('message.content') ?? '');

        return $this->decodeJsonContent($content);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function callGemini(string $systemPrompt, string $promptJson): ?array
    {
        $apiKey = (string) config('ai.gemini.api_key');
        if ($apiKey === '') {
            return null;
        }

        $baseUrl = (string) config('ai.gemini.base_url');
        $model = (string) config('ai.gemini.model', 'gemini-2.5-flash');

        $resp = Http::timeout((int) config('ai.timeout', 15))
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->post("{$baseUrl}/models/{$model}:generateContent", [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt.' Jawab HANYA dalam format JSON valid berbahasa Indonesia.']],
                ],
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $promptJson]]],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.2,
                ],
            ]);

        if (! $resp->successful()) {
            throw new DomainException("Gemini HTTP {$resp->status()}");
        }

        $content = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');

        return $this->decodeJsonContent($content);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function callOpenAi(string $systemPrompt, string $promptJson): ?array
    {
        $apiKey = (string) config('ai.openai.api_key');
        if ($apiKey === '') {
            return null;
        }

        $baseUrl = (string) config('ai.openai.base_url');
        $model = (string) config('ai.openai.model', 'gpt-4o-mini');

        $resp = Http::timeout((int) config('ai.timeout', 15))
            ->withToken($apiKey)
            ->post("{$baseUrl}/chat/completions", [
                'model' => $model,
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.2,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt.' Jawab HANYA dalam format JSON valid berbahasa Indonesia.'],
                    ['role' => 'user', 'content' => $promptJson],
                ],
            ]);

        if (! $resp->successful()) {
            throw new DomainException("OpenAI HTTP {$resp->status()}");
        }

        $content = (string) ($resp->json('choices.0.message.content') ?? '');

        return $this->decodeJsonContent($content);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonContent(string $content): ?array
    {
        $trimmed = trim($content);
        if (str_starts_with($trimmed, '```')) {
            $trimmed = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $trimmed) ?? $trimmed;
        }
        $decoded = json_decode($trimmed, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function resolveModelName(string $provider): string
    {
        return match ($provider) {
            'ollama' => (string) config('ai.ollama.model', 'qwen2.5:7b'),
            'gemini' => (string) config('ai.gemini.model', 'gemini-2.5-flash'),
            'openai' => (string) config('ai.openai.model', 'gpt-4o-mini'),
            default => 'simrs-clinical-rules-v1',
        };
    }
}
