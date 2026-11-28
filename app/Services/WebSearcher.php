<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WebSearcher
{
    // free search through DuckDuckGo's plain html page, no api key
    public function search(string $query): array
    {
        $response = Http::timeout(15)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebsiteBuilder)'])
            ->get('https://html.duckduckgo.com/html/', ['q' => $query]);

        if ($response->failed()) {
            return []; // caller asks the user to paste details instead
        }

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $response->body());
        $xpath = new \DOMXPath($dom);

        $results = [];
        foreach ($xpath->query('//div[contains(@class,"result__body")]') as $box) {
            $link = $xpath->query('.//a[contains(@class,"result__a")]', $box)->item(0);
            if (!$link) {
                continue;
            }

            // the real address is hidden inside the uddg parameter
            $href = $link->getAttribute('href');
            parse_str(parse_url($href, PHP_URL_QUERY) ?? '', $params);
            $url = $params['uddg'] ?? $href;
            if (str_starts_with($url, '//')) {
                $url = 'https:' . $url;
            }
            if (!str_starts_with($url, 'http') || str_contains($url, 'duckduckgo.com')) {
                continue; // skip ads and junk
            }

            $snippet = $xpath->query('.//*[contains(@class,"result__snippet")]', $box)->item(0);

            $results[] = [
                'title' => trim($link->textContent),
                'url' => $url,
                'snippet' => $snippet ? trim($snippet->textContent) : '',
            ];

            if (count($results) >= 6) {
                break;
            }
        }

        return $results;
    }
}