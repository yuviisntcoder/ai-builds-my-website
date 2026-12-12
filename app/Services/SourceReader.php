<?php

namespace App\Services;

use App\Models\Source;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

class SourceReader
{
    // these sites block scrapers, so we don't even try
    private array $blockedHosts = [
        'instagram.com', 'facebook.com', 'fb.com', 'linkedin.com',
        'google.com', 'goo.gl',
    ];

    public function read(Source $source): void
    {
        try {
            $text = $source->type === 'file'
                ? $this->readFile($source)
                : $this->readLink($source);
        } catch (\Throwable $e) {
            $source->update(['status' => 'failed']);
            return;
        }

        if ($text === 'BLOCKED') {
            $source->update(['status' => 'blocked']);
            return;
        }

        // cap the size so one huge file can't flood the AI later
        $source->update([
            'status' => 'ok',
            'raw_text' => $text ? mb_substr($text, 0, 20000) : null,
        ]);
    }

    private function readFile(Source $source): ?string
    {
        $path = Storage::disk('public')->path($source->location);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($ext === 'pdf') {
            return (new Parser())->parseFile($path)->getText();
        }
        if ($ext === 'txt') {
            return file_get_contents($path);
        }
        return null; // photos are only shown on the site, we don't read them
    }

    private function readLink(Source $source): ?string
    {
        $host = strtolower(parse_url($source->location, PHP_URL_HOST) ?? '');
        $host = preg_replace('/^www\./', '', $host);

        foreach ($this->blockedHosts as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                return 'BLOCKED';
            }
        }

        // don't let a link make our server call itself or the local network
        $ip = gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException('private address');
        }

        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebsiteBuilder)'])
            ->get($source->location);

        if ($response->failed()) {
            throw new \RuntimeException('page not reachable');
        }

        // remove scripts and styles, then all tags, then extra spaces
        $html = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $response->body());
        $text = html_entity_decode(strip_tags($html));

        return trim(preg_replace('/\s+/', ' ', $text));
    }
}app/Services/GeminiClient.php