<?php

declare(strict_types=1);

namespace ShotAPI;

use Exception;

/**
 * ShotAPI PHP Client
 *
 * Official PHP SDK for ShotAPI - Screenshot & Rendering API
 *
 * @example
 * $client = new ShotAPI\Client('sk_your_api_key');
 * $image = $client->screenshot('https://example.com');
 * file_put_contents('screenshot.png', $image);
 */
class Client
{
    private string $apiKey;
    private string $baseUrl;
    private int $timeout;

    public function __construct(string $apiKey, string $baseUrl = 'https://shotapi.net', int $timeout = 60)
    {
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
    }

    /**
     * Take a screenshot of a URL
     *
     * @param string $url The URL to capture
     * @param array $options Screenshot options
     * @return string Binary image data
     * @throws ShotAPIException
     */
    public function screenshot(string $url, array $options = []): string
    {
        $payload = array_merge(['url' => $url], $this->convertOptions($options));
        return $this->request('/v1/screenshot', $payload);
    }

    /**
     * Render HTML/CSS to an image
     *
     * @param string $html HTML content to render
     * @param array $options Render options
     * @return string Binary image data
     * @throws ShotAPIException
     */
    public function render(string $html, array $options = []): string
    {
        $payload = array_merge(['html' => $html], $this->convertOptions($options));
        return $this->request('/v1/render', $payload);
    }

    /**
     * Extract metadata from a URL
     *
     * @param string $url The URL to analyze
     * @param array $options Metadata options
     * @return array Metadata result
     * @throws ShotAPIException
     */
    public function metadata(string $url, array $options = []): array
    {
        $payload = array_merge(['url' => $url], $this->convertOptions($options));
        $response = $this->request('/v1/metadata', $payload, true);
        return json_decode($response, true);
    }

    /**
     * Take screenshots of multiple URLs
     *
     * @param array $urls List of URLs to capture
     * @param array $options Screenshot options
     * @return array Batch result
     * @throws ShotAPIException
     */
    public function batch(array $urls, array $options = []): array
    {
        $payload = [
            'urls' => $urls,
            'options' => $this->convertOptions($options),
        ];
        $response = $this->request('/v1/batch', $payload, true);
        return json_decode($response, true);
    }

    /**
     * Compare two URLs visually
     *
     * @param string $urlA First URL
     * @param string $urlB Second URL
     * @param array $options Diff options
     * @return array ['image' => binary data, 'percentage' => float]
     * @throws ShotAPIException
     */
    public function diff(string $urlA, string $urlB, array $options = []): array
    {
        $payload = [
            'url_a' => $urlA,
            'url_b' => $urlB,
        ];

        if (isset($options['width'])) {
            $payload['width'] = $options['width'];
        }
        if (isset($options['height'])) {
            $payload['height'] = $options['height'];
        }

        $ch = curl_init($this->baseUrl . '/v1/diff');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-API-Key: ' . $this->apiKey,
            ],
            CURLOPT_HEADER => true,
        ]);

        $response = curl_exec($ch);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headers = substr($response, 0, $headerSize);
        $body = substr($response, $headerSize);
        curl_close($ch);

        if ($httpCode >= 400) {
            throw new ShotAPIException($body, $httpCode);
        }

        $percentage = 0.0;
        if (preg_match('/X-Diff-Percentage:\s*([\d.]+)/i', $headers, $matches)) {
            $percentage = (float) $matches[1];
        }

        return [
            'image' => $body,
            'percentage' => $percentage,
        ];
    }

    /**
     * Convert camelCase options to snake_case for API
     */
    private function convertOptions(array $options): array
    {
        $converted = [];
        $mapping = [
            'fullPage' => 'full_page',
            'deviceScaleFactor' => 'device_scale_factor',
            'darkMode' => 'dark_mode',
            'customCss' => 'custom_css',
            'customJs' => 'custom_js',
            'userAgent' => 'user_agent',
            'waitForSelector' => 'wait_for_selector',
            'clickSelector' => 'click_selector',
            'hideSelectors' => 'hide_selectors',
            'blockAds' => 'block_ads',
            'extractMarkdown' => 'extract_markdown',
        ];

        foreach ($options as $key => $value) {
            $snakeKey = $mapping[$key] ?? $key;
            $converted[$snakeKey] = $value;
        }

        return $converted;
    }

    /**
     * Make HTTP request to the API
     */
    private function request(string $endpoint, array $payload, bool $expectJson = false): string
    {
        $ch = curl_init($this->baseUrl . $endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-API-Key: ' . $this->apiKey,
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new ShotAPIException("cURL error: $error");
        }

        if ($httpCode >= 400) {
            throw new ShotAPIException($response, $httpCode);
        }

        return $response;
    }
}

/**
 * ShotAPI Exception
 */
class ShotAPIException extends Exception
{
    private int $statusCode;

    public function __construct(string $message, int $statusCode = 0)
    {
        $this->statusCode = $statusCode;
        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function isAuthError(): bool
    {
        return $this->statusCode === 401;
    }

    public function isRateLimited(): bool
    {
        return $this->statusCode === 429;
    }

    public function isFeatureNotAvailable(): bool
    {
        return $this->statusCode === 403;
    }
}
