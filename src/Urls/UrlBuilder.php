<?php

declare(strict_types=1);

namespace League\Glide\Urls;

use League\Glide\Signatures\SignatureInterface;

class UrlBuilder
{
    /**
     * The base URL.
     */
    protected string $baseUrl;

    /**
     * Whether the base URL is a relative domain.
     */
    protected bool $isRelativeDomain = false;

    /**
     * The HTTP signature used to sign URLs.
     */
    protected ?SignatureInterface $signature = null;

    /**
     * Create UrlBuilder instance.
     *
     * @param string                  $baseUrl   The base URL.
     * @param SignatureInterface|null $signature The HTTP signature used to sign URLs.
     */
    public function __construct(string $baseUrl = '', ?SignatureInterface $signature = null)
    {
        $this->setBaseUrl($baseUrl);
        $this->setSignature($signature);
    }

    /**
     * Set the base URL.
     *
     * @param string $baseUrl The base URL.
     */
    public function setBaseUrl(string $baseUrl): void
    {
        $this->isRelativeDomain = str_starts_with($baseUrl, '//');

        if ($this->isRelativeDomain) {
            $baseUrl = 'http:' . $baseUrl;
        }

        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * Set the HTTP signature.
     *
     * @param SignatureInterface|null $signature The HTTP signature used to sign URLs.
     */
    public function setSignature(?SignatureInterface $signature = null): void
    {
        $this->signature = $signature;
    }

    /**
     * Get the URL.
     *
     * @param string               $path   The resource path.
     * @param array<string, mixed> $params The manipulation parameters.
     *
     * @return string The URL.
     */
    public function getUrl(string $path, array $params = []): string
    {
        $parts = parse_url($this->baseUrl);

        if ($parts === false) {
            throw new \InvalidArgumentException('Not a valid path.');
        }

        $basePath = trim($parts['path'] ?? '', '/');
        $path = trim($path, '/');

        // The path is a file path, not a URL, so characters such as spaces, `#` and `?`
        // in file names must be encoded rather than treated as URL syntax. The signature
        // is generated for the decoded path, which is what request handlers validate.
        $decodedPath = '/' . ($basePath !== '' ? $basePath . '/' : '') . $path;
        $encodedPath = '/' . ($basePath !== '' ? $basePath . '/' : '')
            . implode('/', array_map('rawurlencode', explode('/', $path)));

        $parts['path'] = $encodedPath;

        if ($this->signature) {
            $params = $this->signature->addSignature($decodedPath, $params);
        }

        return $this->buildUrl($parts, $params);
    }

    /**
     * Build the URL.
     *
     * @param array<string, mixed> $parts  The URL parts.
     * @param array<string, mixed> $params The manipulation parameters.
     *
     * @return string The built URL.
     */
    protected function buildUrl(array $parts, array $params): string
    {
        $url = '';

        if (isset($parts['host'])) {
            if ($this->isRelativeDomain) {
                $url .= '//';
            } else {
                $url .= $parts['scheme'] . '://';
            }

            if (isset($parts['user'])) {
                $url .= $parts['user'];

                if (isset($parts['pass'])) {
                    $url .= ':' . $parts['pass'];
                }

                $url .= '@';
            }

            $url .= $parts['host'];

            if (isset($parts['port'])) {
                $url .= ':' . $parts['port'];
            }
        }

        $url .= $parts['path'];

        if (count($params)) {
            $url .= '?' . http_build_query($params);
        }

        return $url;
    }
}
