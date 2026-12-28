<?php

declare(strict_types=1);

namespace League\Glide;

use League\Flysystem\FilesystemException as FilesystemV2Exception;
use League\Flysystem\FilesystemOperator;
use League\Glide\Api\Api;
use League\Glide\Api\ApiInterface;
use League\Glide\Api\Encoder;
use League\Glide\Filesystem\FileNotFoundException;
use League\Glide\Filesystem\FilesystemException;
use League\Glide\Responses\ResponseFactoryInterface;

class Server
{
    /**
     * Source file system.
     */
    protected FilesystemOperator $source;

    /**
     * Source path prefix.
     */
    protected string $sourcePathPrefix = '';

    /**
     * Cache file system.
     */
    protected FilesystemOperator $cache;

    /**
     * Cache path prefix.
     */
    protected string $cachePathPrefix = '';

    /**
     * Temporary EXIF data directory.
     */
    protected string $tempDir;

    /**
     * Whether to group cache in folders.
     */
    protected bool $groupCacheInFolders = true;

    /**
     * Whether to cache with file extensions.
     */
    protected bool $cacheWithFileExtensions = false;

    /**
     * Image manipulation API.
     */
    protected ApiInterface $api;

    /**
     * Response factory.
     */
    protected ?ResponseFactoryInterface $responseFactory = null;

    /**
     * Base URL.
     */
    protected string $baseUrl = '';

    /**
     * Default image manipulations.
     *
     * @var array<string, mixed>
     */
    protected array $defaults = [];

    /**
     * Preset image manipulations.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $presets = [];

    /**
     * Custom cache path callable.
     */
    protected ?\Closure $cachePathCallable = null;

    /**
     * Create Server instance.
     *
     * @param FilesystemOperator $source Source file system.
     * @param FilesystemOperator $cache  Cache file system.
     * @param ApiInterface       $api    Image manipulation API.
     */
    public function __construct(FilesystemOperator $source, FilesystemOperator $cache, ApiInterface $api)
    {
        $this->setSource($source);
        $this->setCache($cache);
        $this->setApi($api);
        $this->tempDir = sys_get_temp_dir();
    }

    /**
     * Trim path separator from prefix to prevent multiple combined separator.
     */
    private function trimPrefixPathSeparator(string $prefix): string
    {
        if (str_ends_with($prefix, '://')) {
            return rtrim($prefix, '/') . '/';
        }

        return trim($prefix, '/');
    }

    /**
     * Remove filesystem identifier if present.
     */
    private function removeFilesystemIdentifier(string $path): string
    {
        $identifierPos = strpos($path, '://');
        if ($identifierPos === false) {
            return $path;
        }

        return substr($path, $identifierPos + 3);
    }

    /**
     * Check whether a path contains a parent directory traversal segment.
     */
    private function hasPathTraversal(string $path): bool
    {
        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '..') {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the supported formats from the configured encoder.
     *
     * @return array<string, string>
     */
    private function getSupportedFormats(): array
    {
        if ($this->api instanceof Api) {
            $encoder = $this->api->getEncoder();

            return $encoder::supportedFormats();
        }

        return Encoder::supportedFormats();
    }

    /**
     * Resolve the cache file extension from the format parameter or source path.
     *
     * @param array<string, mixed> $params Image manipulation params.
     *
     * @throws \InvalidArgumentException
     */
    private function getCacheExtension(string $path, array $params): string
    {
        $supportedFormats = $this->getSupportedFormats();

        if (array_key_exists('fm', $params) && $params['fm'] !== null && $params['fm'] !== '') {
            $format = $params['fm'];

            if (!is_scalar($format)) {
                throw new \InvalidArgumentException('Invalid format provided.');
            }

            $format = strtolower((string) $format);
            if (!array_key_exists($format, $supportedFormats)) {
                throw new \InvalidArgumentException("Invalid format provided: {$format}");
            }

            return $format === 'pjpg' ? 'jpg' : $format;
        }

        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === '' || !array_key_exists($extension, $supportedFormats)) {
            return '';
        }

        return $extension === 'pjpg' ? 'jpg' : $extension;
    }

    /**
     * Set source file system.
     *
     * @param FilesystemOperator $source Source file system.
     */
    public function setSource(FilesystemOperator $source): void
    {
        $this->source = $source;
    }

    /**
     * Get source file system.
     *
     * @return FilesystemOperator Source file system.
     */
    public function getSource(): FilesystemOperator
    {
        return $this->source;
    }

    /**
     * Set source path prefix.
     *
     * @param string $sourcePathPrefix Source path prefix.
     */
    public function setSourcePathPrefix(string $sourcePathPrefix): void
    {
        $this->sourcePathPrefix = $this->trimPrefixPathSeparator($sourcePathPrefix);
    }

    /**
     * Get source path prefix.
     *
     * @return string Source path prefix.
     */
    public function getSourcePathPrefix(): string
    {
        return $this->sourcePathPrefix;
    }

    /**
     * Get source path.
     *
     * @param string $path Image path.
     *
     * @return string The source path.
     *
     * @throws FileNotFoundException
     */
    public function getSourcePath(string $path): string
    {
        $path = trim($path, '/');

        $baseUrl = $this->baseUrl . '/';

        if (substr($path, 0, strlen($baseUrl)) === $baseUrl) {
            $path = trim(substr($path, strlen($baseUrl)), '/');
        }

        if ($path === '') {
            throw new FileNotFoundException('Image path missing.');
        }

        if ($this->sourcePathPrefix) {
            $path = $this->sourcePathPrefix . '/' . $path;
        }

        $path = rawurldecode($path);
        if ($this->hasPathTraversal($path)) {
            throw new FileNotFoundException('Image path contains invalid directory traversal.');
        }

        return $path;
    }

    /**
     * Check if a source file exists.
     *
     * @param string $path Image path.
     *
     * @return bool Whether the source file exists.
     *
     * @throws FileNotFoundException
     */
    public function sourceFileExists(string $path): bool
    {
        try {
            return $this->source->fileExists($this->getSourcePath($path));
        } catch (FilesystemV2Exception $exception) {
            return false;
        }
    }

    /**
     * Set base URL.
     *
     * @param string $baseUrl Base URL.
     */
    public function setBaseUrl(string $baseUrl): void
    {
        $this->baseUrl = trim($baseUrl, '/');
    }

    /**
     * Get base URL.
     *
     * @return string Base URL.
     */
    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Set cache file system.
     *
     * @param FilesystemOperator $cache Cache file system.
     */
    public function setCache(FilesystemOperator $cache): void
    {
        $this->cache = $cache;
    }

    /**
     * Get cache file system.
     *
     * @return FilesystemOperator Cache file system.
     */
    public function getCache(): FilesystemOperator
    {
        return $this->cache;
    }

    /**
     * Set cache path prefix.
     *
     * @param string $cachePathPrefix Cache path prefix.
     */
    public function setCachePathPrefix(string $cachePathPrefix): void
    {
        $this->cachePathPrefix = $this->trimPrefixPathSeparator($cachePathPrefix);
    }

    /**
     * Get cache path prefix.
     *
     * @return string Cache path prefix.
     */
    public function getCachePathPrefix(): string
    {
        return $this->cachePathPrefix;
    }

    /**
     * Get temporary EXIF data directory.
     */
    public function getTempDir(): string
    {
        return $this->tempDir;
    }

    /**
     * Set temporary EXIF data directory. This directory must be a local path and exists on the filesystem.
     *
     * @throws \InvalidArgumentException
     */
    public function setTempDir(string $tempDir): void
    {
        if (!$tempDir || !is_dir($tempDir)) {
            throw new \InvalidArgumentException(sprintf('Invalid temp dir provided: "%s" does not exist.', $tempDir));
        }

        $this->tempDir = rtrim($tempDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }

    /**
     * Set the group cache in folders setting.
     *
     * @param bool $groupCacheInFolders Whether to group cache in folders.
     */
    public function setGroupCacheInFolders(bool $groupCacheInFolders): void
    {
        $this->groupCacheInFolders = $groupCacheInFolders;
    }

    /**
     * Get the group cache in folders setting.
     *
     * @return bool Whether to group cache in folders.
     */
    public function getGroupCacheInFolders(): bool
    {
        return $this->groupCacheInFolders;
    }

    /**
     * Set the cache with file extensions setting.
     *
     * @param bool $cacheWithFileExtensions Whether to cache with file extensions.
     */
    public function setCacheWithFileExtensions(bool $cacheWithFileExtensions): void
    {
        $this->cacheWithFileExtensions = $cacheWithFileExtensions;
    }

    /**
     * Get the cache with file extensions setting.
     *
     * @return bool Whether to cache with file extensions.
     */
    public function getCacheWithFileExtensions(): bool
    {
        return $this->cacheWithFileExtensions;
    }

    /**
     * Set a custom cachePathCallable.
     *
     * @param \Closure|null $cachePathCallable The custom cache path callable. It receives the same arguments as @see getCachePath
     */
    public function setCachePathCallable(?\Closure $cachePathCallable): void
    {
        $this->cachePathCallable = $cachePathCallable;
    }

    /**
     * Gets the custom cachePathCallable.
     *
     * @return \Closure|null The custom cache path callable. It receives the same arguments as @see getCachePath
     */
    public function getCachePathCallable(): ?\Closure
    {
        return $this->cachePathCallable;
    }

    /**
     * Get cache path.
     *
     * @param string               $path   Image path.
     * @param array<string, mixed> $params Image manipulation params.
     *
     * @return string Cache path.
     *
     * @throws FileNotFoundException
     */
    public function getCachePath(string $path, array $params = []): string
    {
        $customCallable = $this->getCachePathCallable();
        if ($customCallable !== null) {
            $boundCallable = \Closure::bind($customCallable, $this, static::class);
            if ($boundCallable === null) {
                throw new \UnexpectedValueException('Invalid cache path callable');
            }

            return $boundCallable($path, $params);
        }

        $sourcePath = $this->getSourcePath($path);

        if ($this->sourcePathPrefix) {
            $sourcePath = substr($sourcePath, strlen($this->sourcePathPrefix) + 1);
        }

        $params = $this->getAllParams($params);
        unset($params['s'], $params['p']);
        ksort($params);

        $cachedPath = hash('xxh3', $sourcePath . '?' . http_build_query($params));

        $identifierPos = strpos($sourcePath, '://');
        if ($identifierPos !== false) {
            $sourcePath = substr($sourcePath, $identifierPos + 3);
        }

        if ($this->groupCacheInFolders) {
            $cachedPath = $sourcePath . '/' . $cachedPath;
        }

        if ($this->cachePathPrefix) {
            $cachedPath = $this->cachePathPrefix . '/' . $this->removeFilesystemIdentifier($cachedPath);
        }

        if ($this->cacheWithFileExtensions) {
            $ext = $this->getCacheExtension($path, $params);
            if ($ext !== '') {
                $cachedPath .= '.' . $ext;
            }
        }

        if ($this->hasPathTraversal($cachedPath)) {
            throw new \InvalidArgumentException('Invalid cache path.');
        }

        return $cachedPath;
    }

    /**
     * Check if a cache file exists.
     *
     * @param string               $path   Image path.
     * @param array<string, mixed> $params Image manipulation params.
     *
     * @return bool Whether the cache file exists.
     */
    public function cacheFileExists(string $path, array $params): bool
    {
        try {
            return $this->cache->fileExists(
                $this->getCachePath($path, $params),
            );
        } catch (FilesystemV2Exception $exception) {
            return false;
        }
    }

    /**
     * Delete cached manipulations for an image.
     *
     * @param string $path Image path.
     *
     * @return bool Whether the delete succeeded.
     */
    public function deleteCache(string $path): bool
    {
        if (!$this->groupCacheInFolders) {
            throw new \InvalidArgumentException('Deleting cached image manipulations is not possible when grouping cache into folders is disabled.');
        }

        try {
            $this->cache->deleteDirectory(
                dirname($this->getCachePath($path)),
            );

            return true;
        } catch (FilesystemV2Exception $exception) {
            return false;
        }
    }

    /**
     * Set image manipulation API.
     *
     * @param ApiInterface $api Image manipulation API.
     */
    public function setApi(ApiInterface $api): void
    {
        $this->api = $api;
    }

    /**
     * Get image manipulation API.
     *
     * @return ApiInterface Image manipulation API.
     */
    public function getApi(): ApiInterface
    {
        return $this->api;
    }

    /**
     * Set default image manipulations.
     *
     * @param array<string, mixed> $defaults Default image manipulations.
     */
    public function setDefaults(array $defaults): void
    {
        $this->defaults = $defaults;
    }

    /**
     * Get default image manipulations.
     *
     * @return array<string, mixed> Default image manipulations.
     */
    public function getDefaults(): array
    {
        return $this->defaults;
    }

    /**
     * Set preset image manipulations.
     *
     * @param array<string, array<string, mixed>> $presets Preset image manipulations.
     */
    public function setPresets(array $presets): void
    {
        $this->presets = $presets;
    }

    /**
     * Get preset image manipulations.
     *
     * @return array<string, array<string, mixed>> Preset image manipulations.
     */
    public function getPresets(): array
    {
        return $this->presets;
    }

    /**
     * Get all image manipulations params, including defaults and presets.
     *
     * @param array<string, string|int> $params Image manipulation params.
     *
     * @return array<string, string|int> All image manipulation params.
     */
    public function getAllParams(array $params): array
    {
        $all = $this->defaults;

        if (isset($params['p'])) {
            foreach (explode(',', (string) $params['p']) as $preset) {
                if (isset($this->presets[$preset])) {
                    $all = array_merge($all, $this->presets[$preset]);
                }
            }
        }

        return array_filter(array_merge($all, $params), fn($key) => in_array($key, $this->api->getApiParams(), true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Set response factory.
     *
     * @param ?ResponseFactoryInterface $responseFactory Response factory.
     */
    public function setResponseFactory(?ResponseFactoryInterface $responseFactory = null): void
    {
        $this->responseFactory = $responseFactory;
    }

    /**
     * Get response factory.
     *
     * @return ResponseFactoryInterface|null Response factory.
     */
    public function getResponseFactory(): ?ResponseFactoryInterface
    {
        return $this->responseFactory;
    }

    /**
     * Generate and return image response.
     *
     * @param string               $path   Image path.
     * @param array<string, mixed> $params Image manipulation params.
     *
     * @return mixed Image response.
     *
     * @throws \InvalidArgumentException
     * @throws FileNotFoundException
     * @throws FilesystemException
     */
    public function getImageResponse(string $path, array $params): mixed
    {
        if (is_null($this->responseFactory)) {
            throw new \InvalidArgumentException('Unable to get image response, no response factory defined.');
        }

        $path = $this->makeImage($path, $params);

        return $this->responseFactory->create($this->cache, $path);
    }

    /**
     * Generate and return Base64 encoded image.
     *
     * @param string               $path   Image path.
     * @param array<string, mixed> $params Image manipulation params.
     *
     * @return string Base64 encoded image.
     *
     * @throws FileNotFoundException
     * @throws FilesystemException
     */
    public function getImageAsBase64(string $path, array $params): string
    {
        $path = $this->makeImage($path, $params);

        try {
            $source = $this->cache->read($path);

            return 'data:' . $this->cache->mimeType($path) . ';base64,' . base64_encode($source);
        } catch (FilesystemV2Exception $exception) {
            throw new FilesystemException('Could not read the image `' . $path . '`.');
        }
    }

    /**
     * Generate and output image.
     *
     * @param string               $path   Image path.
     * @param array<string, mixed> $params Image manipulation params.
     *
     * @throws \InvalidArgumentException
     * @throws FileNotFoundException
     * @throws FilesystemException
     */
    public function outputImage(string $path, array $params): void
    {
        $path = $this->makeImage($path, $params);

        try {
            header('Content-Type:' . $this->cache->mimeType($path));
            header('Content-Length:' . $this->cache->fileSize($path));
            header('Cache-Control:max-age=31536000, public');
            header('Expires:' . date_create('+1 years')->format('D, d M Y H:i:s') . ' GMT');

            $stream = $this->cache->readStream($path);

            if (ftell($stream) !== 0) {
                rewind($stream);
            }
            fpassthru($stream);
            fclose($stream);
        } catch (FilesystemV2Exception $exception) {
            throw new FilesystemException('Could not read the image `' . $path . '`.');
        }
    }

    /**
     * Generate manipulated image.
     *
     * @param string               $path   Image path.
     * @param array<string, mixed> $params Image manipulation params.
     *
     * @return string Cache path.
     *
     * @throws FileNotFoundException
     * @throws FilesystemException
     */
    public function makeImage(string $path, array $params): string
    {
        $sourcePath = $this->getSourcePath($path);
        $cachedPath = $this->getCachePath($path, $params);

        if ($this->cacheFileExists($path, $params) === true) {
            return $cachedPath;
        }

        if ($this->sourceFileExists($path) === false) {
            throw new FileNotFoundException('Could not find the image `' . $sourcePath . '`.');
        }

        try {
            $source = $this->source->read(
                $sourcePath,
            );
        } catch (FilesystemV2Exception $exception) {
            throw new FilesystemException('Could not read the image `' . $sourcePath . '`.', 0, $exception);
        }

        try {
            $this->cache->write(
                $cachedPath,
                $this->api->run($source, $this->getAllParams($params)),
            );
        } catch (FilesystemV2Exception $exception) {
            throw new FilesystemException('Could not write the image `' . $cachedPath . '`.', 0, $exception);
        }

        return $cachedPath;
    }
}
