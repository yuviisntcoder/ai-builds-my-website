<?php

namespace App\Services;

use App\Models\Source;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

class SourceReader
{
    // these sites block scrapers, so we don't even try
    private const BLOCKED_HOSTS = [
        'instagram.com', 'facebook.com', 'fb.com', 'linkedin.com',
        'google.com', 'goo.gl',
    ];

    // reads one source and saves the result on it (status and raw_text)
    public function read(Source $source): void
    {
        if ($source->type !== 'file' && $this->isBlockedHost($source->location)) {
            $source->update(['status' => 'blocked']);

            return;
        }

        try {
            $text = $source->type === 'file'
                ? $this->readFile($source)
                : $this->readLink($source);
        } catch (\Throwable $e) {
            $source->update(['status' => 'failed']);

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
            return (new Parser)->parseFile($path)->getText();
        }
        if ($ext === 'txt') {
            return file_get_contents($path);
        }

        return null; // photos are only shown on the site, we don't read them
    }

    private function readLink(Source $source): string
    {
        if ($this->isPrivateAddress($this->hostOf($source->location))) {
            throw new \RuntimeException('private address');
        }

        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebsiteBuilder)'])
            ->withOptions(['allow_redirects' => false])
            ->get($source->location);

        if ($response->failed()) {
            throw new \RuntimeException('page not reachable');
        }

        // remove scripts and styles, then all tags, then extra spaces
        $html = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $response->body());
        $text = html_entity_decode(strip_tags($html));

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    private function hostOf(?string $url): string
    {
        $host = strtolower(parse_url((string) $url, PHP_URL_HOST) ?? '');

        return preg_replace('/^www\./', '', $host);
    }

    private function isBlockedHost(?string $url): bool
    {
        $host = $this->hostOf($url);

        foreach (self::BLOCKED_HOSTS as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }

    // true when the link points at our own machine or the local network
    private function isPrivateAddress(string $host): bool
    {
        $ip = gethostbyname($host);
        $isPublicIp = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

        return $isPublicIp === false;
    }
}
