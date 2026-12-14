<?php

namespace Tests\Unit;

use App\Exceptions\AiUnavailableException;
use App\Services\GeminiClient;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    public function test_it_reports_missing_configuration_before_calling_gemini(): void
    {
        config()->set('services.gemini.key', null);
        config()->set('services.gemini.model', null);

        $this->expectException(AiUnavailableException::class);
        $this->expectExceptionMessage('Gemini is not configured');

        app(GeminiClient::class)->askJson('system', 'prompt');
    }
}
