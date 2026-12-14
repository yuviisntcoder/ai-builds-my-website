<?php

namespace App\Services;

use App\Exceptions\AiUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class GeminiClient
{
    // Google sends these codes when it is busy, so we try again
    private const RETRY_STATUSES = [429, 500, 503];

    // sends one prompt, gives back the answer as a php array
    public function askJson(string $system, string $prompt): array
    {
        $model = config('services.gemini.model');
        $key = config('services.gemini.key');

        if (! $model || ! $key) {
            throw new AiUnavailableException('Gemini is not configured');
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        try {
            $response = Http::timeout(45)
                ->retry(3, 2000, fn ($e) => $this->shouldRetry($e), throw: false)
                ->withHeaders(['x-goog-api-key' => $key])
                ->post($url, [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json'],
                ]);
        } catch (ConnectionException $e) {
            throw new AiUnavailableException('timeout or no connection');
        }

        if ($response->failed()) {
            throw new AiUnavailableException('Gemini returned '.$response->status());
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        $data = json_decode($text ?? '', true);

        // empty or broken answer counts as a failure too
        if (! is_array($data)) {
            throw new AiUnavailableException('Gemini sent an answer we could not read');
        }

        return $data;
    }

    private function shouldRetry(\Throwable $e): bool
    {
        return $e instanceof RequestException
            && in_array($e->response->status(), self::RETRY_STATUSES, true);
    }
}
