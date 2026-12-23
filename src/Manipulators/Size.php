<?php

declare(strict_types=1);

namespace League\Glide\Manipulators;

use Intervention\Image\Color;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Size as ImageSize;

class Size extends BaseManipulator
{
    /**
     * Maximum image size in pixels.
     */
    protected ?int $maxImageSize = null;

    /**
     * Create Size instance.
     *
     * @param int|null $maxImageSize Maximum image size in pixels.
     */
    public function __construct(?int $maxImageSize = null)
    {
        $this->maxImageSize = $maxImageSize;
    }

    public function getApiParams(): array
    {
        return ['w', 'h', 'fit', 'dpr'];
    }

    /**
     * Set the maximum image size.
     *
     * @param int|null $maxImageSize Maximum image size in pixels.
     */
    public function setMaxImageSize(?int $maxImageSize = null): void
    {
        $this->maxImageSize = $maxImageSize;
    }

    /**
     * Get the maximum image size.
     *
     * @return int|null Maximum image size in pixels.
     */
    public function getMaxImageSize(): ?int
    {
        return $this->maxImageSize;
    }

    /**
     * Perform size image manipulation.
     *
     * @param ImageInterface $image The source image.
     *
     * @return ImageInterface The manipulated image.
     */
    public function run(ImageInterface $image): ImageInterface
    {
        $width = $this->getWidth();
        $height = $this->getHeight();
        $fit = $this->getFit();
        $dpr = $this->getDpr();

        [$width, $height] = $this->resolveMissingDimensions($image, $width, $height);
        [$width, $height] = $this->applyDpr($width, $height, $dpr);
        [$width, $height] = $this->limitImageSize($width, $height);

        if ($width !== $image->width() || $height !== $image->height() || $this->getCrop()[2] !== 1.0) {
            $image = $this->runResize($image, $fit, $width, $height);
        }

        return $image;
    }

    /**
     * Resolve width.
     *
     * @return int|null The resolved width.
     */
    public function getWidth(): ?int
    {
        $w = (int) $this->getParam('w');

        return $w <= 0 ? null : $w;
    }

    /**
     * Resolve height.
     *
     * @return int|null The resolved height.
     */
    public function getHeight(): ?int
    {
        $h = (int) $this->getParam('h');

        return $h <= 0 ? null : $h;
    }

    /**
     * Resolve fit.
     *
     * @return string The resolved fit.
     */
    public function getFit(): string
    {
        $fit = (string) $this->getParam('fit');

        if (in_array($fit, ['contain', 'fill', 'max', 'stretch', 'fill-max', 'cover'], true)) {
            return $fit;
        }

        if (preg_match('/^(crop|cover)(-top-left|-top|-top-right|-left|-center|-right|-bottom-left|-bottom|-bottom-right?)*$/', $fit)) {
            return 'cover';
        }

        if (preg_match('/^(crop)(-[\d]{1,3}-[\d]{1,3}(?:-[\d]{1,3}(?:\.\d+)?)?)*$/', $fit)) {
            return 'crop';
        }

        return 'contain';
    }

    /**
     * Resolve the device pixel ratio.
     *
     * @return float The device pixel ratio.
     */
    public function getDpr(): float
    {
        $dpr = $this->getParam('dpr');

        if (!is_numeric($dpr)) {
            return 1.0;
        }

        if ($dpr <= 0 || $dpr > 8) {
            return 1.0;
        }

        return (float) $dpr;
    }

    /**
     * Resolve the largest edge, in pixels, the resize may need from its source.
     *
     * Every fit method downscales a source whose shortest side is at least this long.
     *
     * @return int|null The edge length, or null when no resize is requested.
     */
    public function getRequiredSourceEdge(): ?int
    {
        $edge = max($this->getWidth() ?? 0, $this->getHeight() ?? 0);

        if ($edge === 0) {
            return null;
        }

        $zoom = $this->getFit() === 'crop' ? max($this->getCrop()[2], 1.0) : 1.0;
        $required = (int) ceil($edge * $this->getDpr() * $zoom);

        return $required > 0 ? $required : null;
    }

    /**
     * Resolve missing image dimensions.
     *
     * @param ImageInterface $image  The source image.
     * @param int|null       $width  The image width.
     * @param int|null       $height The image height.
     *
     * @return array<int, int> The resolved width and height.
     */
    public function resolveMissingDimensions(ImageInterface $image, ?int $width = null, ?int $height = null): array
    {
        if (is_null($width) and is_null($height)) {
            $width = $image->width();
            $height = $image->height();
        }

        if (is_null($width) || is_null($height)) {
            $size = (new ImageSize($image->width(), $image->height()))
                ->scale($width, $height);

            $width = $size->width();
            $height = $size->height();
        }

        return [
            $width,
            $height,
        ];
    }

    /**
     * Apply the device pixel ratio.
     *
     * @param int   $width  The target image width.
     * @param int   $height The target image height.
     * @param float $dpr    The device pixel ratio.
     *
     * @return array<int, int> The modified width and height.
     */
    public function applyDpr(int $width, int $height, float $dpr): array
    {
        $width = $width * $dpr;
        $height = $height * $dpr;

        return [
            max(1, (int) round($width)),
            max(1, (int) round($height)),
        ];
    }

    /**
     * Limit image size to maximum allowed image size.
     *
     * @param int $width  The image width.
     * @param int $height The image height.
     *
     * @return array<int, int> The limited width and height.
     */
    public function limitImageSize(int $width, int $height): array
    {
        if ($this->maxImageSize !== null) {
            $imageSize = $width * $height;

            if ($imageSize > $this->maxImageSize) {
                $width = $width / sqrt($imageSize / $this->maxImageSize);
                $height = $height / sqrt($imageSize / $this->maxImageSize);

                // Keep at least one pixel per side without exceeding the maximum on the other side.
                $width = max(1, min($width, $this->maxImageSize));
                $height = max(1, min($height, $this->maxImageSize));
            }
        }

        return [
            (int) $width,
            (int) $height,
        ];
    }

    /**
     * Perform resize image manipulation.
     *
     * @param ImageInterface $image  The source image.
     * @param string         $fit    The fit.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return ImageInterface The manipulated image.
     */
    public function runResize(ImageInterface $image, string $fit, int $width, int $height): ImageInterface
    {
        if ($fit === 'contain') {
            return $this->runContainResize($image, $width, $height);
        }

        if ($fit === 'fill') {
            return $this->runFillResize($image, $width, $height);
        }

        if ($fit === 'fill-max') {
            return $this->runFillMaxResize($image, $width, $height);
        }

        if ($fit === 'max') {
            return $this->runMaxResize($image, $width, $height);
        }

        if ($fit === 'stretch') {
            return $this->runStretchResize($image, $width, $height);
        }

        if ($fit === 'cover') {
            return $this->runCoverResize($image, $width, $height);
        }

        if ($fit === 'crop') {
            return $this->runCropResize($image, $width, $height);
        }

        return $image;
    }

    /**
     * Perform contain resize image manipulation.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return ImageInterface The manipulated image.
     */
    public function runContainResize(ImageInterface $image, int $width, int $height): ImageInterface
    {
        return $image->scale($width, $height);
    }

    /**
     * Perform max resize image manipulation.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return ImageInterface The manipulated image.
     */
    public function runMaxResize(ImageInterface $image, int $width, int $height): ImageInterface
    {
        return $image->scaleDown($width, $height);
    }

    /**
     * Perform fill resize image manipulation.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return ImageInterface The manipulated image.
     */
    public function runFillResize(ImageInterface $image, int $width, int $height): ImageInterface
    {
        return $image->containDown($width, $height, Color::transparent()->toString());
    }

    /**
     * Perform fill-max resize image manipulation.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return ImageInterface The manipulated image.
     */
    public function runFillMaxResize(ImageInterface $image, int $width, int $height): ImageInterface
    {
        return $image->contain($width, $height, Color::transparent()->toString());
    }

    /**
     * Perform stretch resize image manipulation.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return ImageInterface The manipulated image.
     */
    public function runStretchResize(ImageInterface $image, int $width, int $height): ImageInterface
    {
        return $image->resize($width, $height);
    }

    /**
     * Perform crop resize image manipulation.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return ImageInterface The manipulated image.
     */
    public function runCropResize(ImageInterface $image, int $width, int $height): ImageInterface
    {
        [$resize_width, $resize_height] = $this->resolveCropResizeDimensions($image, $width, $height);

        $zoom = $this->getCrop()[2];

        $image->scale((int) ceil($resize_width * $zoom), (int) ceil($resize_height * $zoom));

        [$offset_x, $offset_y] = $this->resolveCropOffset($image, $width, $height);

        return $image->crop($width, $height, $offset_x, $offset_y, Color::transparent()->toString());
    }

    /**
     * Perform crop resize image manipulation.
     *
     * @param ImageInterface $image    The source image.
     * @param int            $width    The width.
     * @param int            $height   The height.
     * @param ?string        $position The position of the crop
     *
     * @return ImageInterface The manipulated image.
     */
    public function runCoverResize(ImageInterface $image, int $width, int $height, ?string $position = null): ImageInterface
    {
        $position ??= str_replace(['crop-', 'cover-'], '', (string) $this->getParam('fit'));

        $position = empty($position) || in_array($position, ['crop', 'cover']) ? 'center' : $position;

        return $image->cover($width, $height, $position);
    }

    /**
     * Resolve the crop resize dimensions.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return array<int, float|int> The resize dimensions.
     */
    public function resolveCropResizeDimensions(ImageInterface $image, int $width, int $height): array
    {
        if ($height > $width * ($image->height() / $image->width())) {
            return [$height * ($image->width() / $image->height()), $height];
        }

        return [$width, $width * ($image->height() / $image->width())];
    }

    /**
     * Resolve the crop offset.
     *
     * @param ImageInterface $image  The source image.
     * @param int            $width  The width.
     * @param int            $height The height.
     *
     * @return array<int, int> The crop offset.
     */
    public function resolveCropOffset(ImageInterface $image, int $width, int $height): array
    {
        [$offset_percentage_x, $offset_percentage_y] = $this->getCrop();

        $offset_x = (int) (($image->width() * $offset_percentage_x / 100) - ($width / 2));
        $offset_y = (int) (($image->height() * $offset_percentage_y / 100) - ($height / 2));

        $max_offset_x = $image->width() - $width;
        $max_offset_y = $image->height() - $height;

        if ($offset_x < 0) {
            $offset_x = 0;
        }

        if ($offset_y < 0) {
            $offset_y = 0;
        }

        if ($offset_x > $max_offset_x) {
            $offset_x = $max_offset_x;
        }

        if ($offset_y > $max_offset_y) {
            $offset_y = $max_offset_y;
        }

        return [$offset_x, $offset_y];
    }

    /**
     * Resolve crop with zoom.
     *
     * @return array{0: int, 1: int, 2: float} The resolved crop.
     */
    public function getCrop(): array
    {
        $cropMethods = [
            'crop-top-left' => [0, 0, 1.0],
            'crop-top' => [50, 0, 1.0],
            'crop-top-right' => [100, 0, 1.0],
            'crop-left' => [0, 50, 1.0],
            'crop-center' => [50, 50, 1.0],
            'crop-right' => [100, 50, 1.0],
            'crop-bottom-left' => [0, 100, 1.0],
            'crop-bottom' => [50, 100, 1.0],
            'crop-bottom-right' => [100, 100, 1.0],
        ];

        $fit = (string) $this->getParam('fit');

        if ($fit === '') {
            return [50, 50, 1.0];
        }

        if (array_key_exists($fit, $cropMethods)) {
            return $cropMethods[$fit];
        }

        if (preg_match('/^crop-([\d]{1,3})-([\d]{1,3})(?:-([\d]{1,3}(?:\.\d+)?))*$/', $fit, $matches)) {
            $matches[3] = $matches[3] ?? 1;

            if ($matches[1] > 100 || $matches[2] > 100 || $matches[3] > 100 || $matches[3] <= 0) {
                return [50, 50, 1.0];
            }

            return [
                (int) $matches[1],
                (int) $matches[2],
                (float) $matches[3],
            ];
        }

        return [50, 50, 1.0];
    }
}
