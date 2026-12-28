<?php

declare(strict_types=1);

namespace League\Glide\Manipulators;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Interfaces\DriverInterface;
use Intervention\Image\Interfaces\ImageInterface;
use League\Flysystem\FilesystemOperator;
use League\Glide\Filesystem\FilesystemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

class WatermarkTest extends TestCase
{
    private $manipulator;

    public function setUp(): void
    {
        $this->manipulator = new Watermark(
            \Mockery::mock('League\Flysystem\FilesystemOperator'),
        );
    }

    public function tearDown(): void
    {
        \Mockery::close();
    }

    public function testCreateInstance()
    {
        $this->assertInstanceOf(Watermark::class, $this->manipulator);
    }

    public function testSetWatermarks()
    {
        $this->manipulator->setWatermarks(\Mockery::mock('League\Flysystem\FilesystemOperator'));
        $this->assertInstanceOf(FilesystemOperator::class, $this->manipulator->getWatermarks());
    }

    public function testGetWatermarks()
    {
        $this->assertInstanceOf(FilesystemOperator::class, $this->manipulator->getWatermarks());
    }

    public function testSetWatermarksPathPrefix()
    {
        $this->manipulator->setWatermarksPathPrefix('watermarks/');
        $this->assertEquals('watermarks', $this->manipulator->getWatermarksPathPrefix());
    }

    public function testGetWatermarksPathPrefix()
    {
        $this->assertEquals('', $this->manipulator->getWatermarksPathPrefix());
    }

    public function testRun()
    {
        $image = \Mockery::mock(ImageInterface::class, function ($mock) {
            $mock->shouldReceive('insert')->once();
            $mock->shouldReceive('driver')->andReturn(\Mockery::mock(DriverInterface::class, function ($mock) {
                $mock->shouldReceive('decodeImage')->with('content')->andReturn(\Mockery::mock(ImageInterface::class, function ($mock) {
                    $mock->shouldReceive('width')->andReturn(0)->once();
                    $mock->shouldReceive('scale')->once();
                }))->once();
            }))->once();
        });

        $this->manipulator->setWatermarks(\Mockery::mock('League\Flysystem\FilesystemOperator', function ($watermarks) {
            $watermarks->shouldReceive('fileExists')->with('image.jpg')->andReturn(true)->once();
            $watermarks->shouldReceive('read')->with('image.jpg')->andReturn('content')->once();
        }));

        $this->manipulator->setParams([
            'mark' => 'image.jpg',
            'markw' => '100',
            'markh' => '100',
            'markpad' => '10',
        ]);

        $this->assertInstanceOf(
            ImageInterface::class,
            $this->manipulator->run($image),
        );
    }

    #[DoesNotPerformAssertions]
    public function testGetImage()
    {
        $this->manipulator->getWatermarks()
            ->shouldReceive('fileExists')
                ->with('watermarks/image.jpg')
                ->andReturn(true)
                ->once()
            ->shouldReceive('read')
                ->with('watermarks/image.jpg')
                ->andReturn('content')
                ->once();

        $this->manipulator->setWatermarksPathPrefix('watermarks');

        $driver = \Mockery::mock(DriverInterface::class);
        $driver->shouldReceive('decodeImage')
               ->with('content')
               ->andReturn(\Mockery::mock(ImageInterface::class))
               ->once();

        $image = \Mockery::mock(ImageInterface::class);
        $image->shouldReceive('driver')
              ->andReturn($driver)
              ->once();

        $this->manipulator->setParams(['mark' => 'image.jpg'])->getImage($image);
    }

    public function testGetImageWithUnreadableSource()
    {
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage('Could not read the image `image.jpg`.');

        $this->manipulator->getWatermarks()
            ->shouldReceive('fileExists')
                ->with('image.jpg')
                ->andReturn(true)
                ->once()
            ->shouldReceive('read')
                ->with('image.jpg')
                ->andThrow('League\Flysystem\UnableToReadFile')
                ->once();

        $image = \Mockery::mock(ImageInterface::class);

        $this->manipulator->setParams(['mark' => 'image.jpg'])->getImage($image);
    }

    public function testGetImageWithoutMarkParam()
    {
        $image = \Mockery::mock(ImageInterface::class);

        $this->assertNull($this->manipulator->getImage($image));
    }

    public function testGetImageWithEmptyMarkParam()
    {
        $image = \Mockery::mock(ImageInterface::class);

        $this->assertNull($this->manipulator->setParams(['mark' => ''])->getImage($image));
    }

    public function testGetImageWithoutWatermarksFilesystem()
    {
        $this->manipulator->setWatermarks(null);

        $image = \Mockery::mock(ImageInterface::class);

        $this->assertNull($this->manipulator->setParams(['mark' => 'image.jpg'])->getImage($image));
    }

    #[DataProvider('traversalMarkProvider')]
    public function testGetImageRejectsPathTraversal(string $mark): void
    {
        $this->manipulator->getWatermarks()->shouldNotReceive('fileExists');
        $this->manipulator->setWatermarksPathPrefix('watermarks');

        $image = \Mockery::mock(ImageInterface::class);

        $this->assertNull($this->manipulator->setParams(['mark' => $mark])->getImage($image));
    }

    /**
     * @return array<array<string>>
     */
    public static function traversalMarkProvider(): array
    {
        return [
            ['../private.jpg'],
            ['images/../../private.jpg'],
            ['images/%2e%2e/private.jpg'],
            ['images%2f..%2fprivate.jpg'],
            ['images\\..\\private.jpg'],
        ];
    }

    public function testGetImageAllowsDotsInFilename(): void
    {
        $this->manipulator->getWatermarks()
            ->shouldReceive('fileExists')
                ->with('logo..png')
                ->andReturn(false)
                ->once();

        $image = \Mockery::mock(ImageInterface::class);

        $this->assertNull($this->manipulator->setParams(['mark' => 'logo..png'])->getImage($image));
    }

    public function testGetDimension()
    {
        $image = \Mockery::mock(ImageInterface::class);
        $image->shouldReceive('width')->andReturn(2000);
        $image->shouldReceive('height')->andReturn(1000);

        $this->assertSame(300.0, $this->manipulator->setParams(['w' => '300'])->getDimension($image, 'w'));
        $this->assertSame(300.0, $this->manipulator->setParams(['w' => 300])->getDimension($image, 'w'));
        $this->assertSame(1000.0, $this->manipulator->setParams(['w' => '50w'])->getDimension($image, 'w'));
        $this->assertSame(500.0, $this->manipulator->setParams(['w' => '50h'])->getDimension($image, 'w'));
        $this->assertSame(null, $this->manipulator->setParams(['w' => '101h'])->getDimension($image, 'w'));
        $this->assertSame(null, $this->manipulator->setParams(['w' => -1])->getDimension($image, 'w'));
        $this->assertSame(null, $this->manipulator->setParams(['w' => ''])->getDimension($image, 'w'));
    }

    public function testGetDpr()
    {
        $this->assertSame(1.0, $this->manipulator->setParams(['dpr' => 'invalid'])->getDpr());
        $this->assertSame(1.0, $this->manipulator->setParams(['dpr' => '-1'])->getDpr());
        $this->assertSame(1.0, $this->manipulator->setParams(['dpr' => '0'])->getDpr());
        $this->assertSame(1.0, $this->manipulator->setParams(['dpr' => '9'])->getDpr());
        $this->assertSame(2.0, $this->manipulator->setParams(['dpr' => '2'])->getDpr());
    }

    public function testGetFit()
    {
        $this->assertSame('contain', $this->manipulator->setParams(['markfit' => 'contain'])->getFit());
        $this->assertSame('max', $this->manipulator->setParams(['markfit' => 'max'])->getFit());
        $this->assertSame('stretch', $this->manipulator->setParams(['markfit' => 'stretch'])->getFit());
        $this->assertSame('crop', $this->manipulator->setParams(['markfit' => 'crop'])->getFit());
        $this->assertSame('crop-top-left', $this->manipulator->setParams(['markfit' => 'crop-top-left'])->getFit());
        $this->assertSame('crop-top', $this->manipulator->setParams(['markfit' => 'crop-top'])->getFit());
        $this->assertSame('crop-top-right', $this->manipulator->setParams(['markfit' => 'crop-top-right'])->getFit());
        $this->assertSame('crop-left', $this->manipulator->setParams(['markfit' => 'crop-left'])->getFit());
        $this->assertSame('crop-center', $this->manipulator->setParams(['markfit' => 'crop-center'])->getFit());
        $this->assertSame('crop-right', $this->manipulator->setParams(['markfit' => 'crop-right'])->getFit());
        $this->assertSame('crop-bottom-left', $this->manipulator->setParams(['markfit' => 'crop-bottom-left'])->getFit());
        $this->assertSame('crop-bottom', $this->manipulator->setParams(['markfit' => 'crop-bottom'])->getFit());
        $this->assertSame('crop-bottom-right', $this->manipulator->setParams(['markfit' => 'crop-bottom-right'])->getFit());
        $this->assertSame('fill', $this->manipulator->setParams(['markfit' => 'fill'])->getFit());
        $this->assertSame('cover', $this->manipulator->setParams(['markfit' => 'cover'])->getFit());
        $this->assertSame('cover-top-left', $this->manipulator->setParams(['markfit' => 'cover-top-left'])->getFit());
        $this->assertSame('crop-25-75', $this->manipulator->setParams(['markfit' => 'crop-25-75'])->getFit());
        $this->assertSame('crop-25-75-1.5', $this->manipulator->setParams(['markfit' => 'crop-25-75-1.5'])->getFit());
        $this->assertSame(null, $this->manipulator->setParams(['markfit' => 'crop-25'])->getFit());
        $this->assertSame(null, $this->manipulator->setParams(['markfit' => 'crop-25-75-0'])->getFit());
        $this->assertSame(null, $this->manipulator->setParams(['markfit' => null])->getFit());
        $this->assertSame(null, $this->manipulator->setParams(['markfit' => 'invalid'])->getFit());
    }

    #[DataProvider('documentedFits')]
    public function testDocumentedFitsProduceTheRequestedSize(string $fit)
    {
        $driver = new GdDriver();
        $mark = (string) $driver->createImage(40, 20)->fill('f00')->encodeUsingFileExtension('png');

        $this->manipulator->setWatermarks(\Mockery::mock(FilesystemOperator::class, [
            'fileExists' => true,
            'read' => $mark,
        ]));

        $image = \Mockery::mock(ImageInterface::class);
        $image->shouldReceive('driver')->andReturn($driver);
        $image->shouldReceive('insert')
            ->withArgs(fn(ImageInterface $watermark) => [$watermark->width(), $watermark->height()] === [100, 100])
            ->once()
            ->andReturnSelf();

        $this->assertSame($image, $this->manipulator->setParams([
            'mark' => 'mark.png',
            'markw' => '100',
            'markh' => '100',
            'markfit' => $fit,
        ])->run($image));
    }

    public static function documentedFits(): array
    {
        return [['fill'], ['stretch'], ['cover'], ['cover-left'], ['crop-25-75']];
    }

    public function testGetPosition()
    {
        $this->assertSame('top-left', $this->manipulator->setParams(['markpos' => 'top-left'])->getPosition());
        $this->assertSame('top', $this->manipulator->setParams(['markpos' => 'top'])->getPosition());
        $this->assertSame('top-right', $this->manipulator->setParams(['markpos' => 'top-right'])->getPosition());
        $this->assertSame('left', $this->manipulator->setParams(['markpos' => 'left'])->getPosition());
        $this->assertSame('center', $this->manipulator->setParams(['markpos' => 'center'])->getPosition());
        $this->assertSame('right', $this->manipulator->setParams(['markpos' => 'right'])->getPosition());
        $this->assertSame('bottom-left', $this->manipulator->setParams(['markpos' => 'bottom-left'])->getPosition());
        $this->assertSame('bottom', $this->manipulator->setParams(['markpos' => 'bottom'])->getPosition());
        $this->assertSame('bottom-right', $this->manipulator->setParams(['markpos' => 'bottom-right'])->getPosition());
        $this->assertSame('bottom-right', $this->manipulator->setParams([])->getPosition());
        $this->assertSame('bottom-right', $this->manipulator->setParams(['markpos' => 'invalid'])->getPosition());
    }

    public function testRunNormalizesAlphaToZeroOneRange()
    {
        $watermarkImage = \Mockery::mock(ImageInterface::class, function ($mock) {
            $mock->shouldReceive('width')->andReturn(0)->once();
            $mock->shouldReceive('scale')->once();
        });

        $image = \Mockery::mock(ImageInterface::class, function ($mock) use ($watermarkImage) {
            $mock->shouldReceive('insert')
                ->withArgs(function ($wm, $x, $y, $pos, $alpha) {
                    return $alpha >= 0 && $alpha <= 1 && $alpha === 0.65;
                })
                ->once()
                ->andReturnSelf();
            $mock->shouldReceive('driver')->andReturn(\Mockery::mock(DriverInterface::class, function ($mock) use ($watermarkImage) {
                $mock->shouldReceive('decodeImage')->with('content')->andReturn($watermarkImage)->once();
            }))->once();
        });

        $this->manipulator->setWatermarks(\Mockery::mock('League\Flysystem\FilesystemOperator', function ($watermarks) {
            $watermarks->shouldReceive('fileExists')->with('image.jpg')->andReturn(true)->once();
            $watermarks->shouldReceive('read')->with('image.jpg')->andReturn('content')->once();
        }));

        $this->manipulator->setParams([
            'mark' => 'image.jpg',
            'markw' => '100',
            'markh' => '100',
            'markpad' => '10',
            'markalpha' => 65,
        ]);

        $result = $this->manipulator->run($image);

        $this->assertInstanceOf(ImageInterface::class, $result);
    }

    public function testRunIgnoresOffsetsWhenCentered()
    {
        $watermarkImage = \Mockery::mock(ImageInterface::class, ['width' => 100, 'height' => 100]);

        $driver = \Mockery::mock(DriverInterface::class, ['decodeImage' => $watermarkImage]);

        $image = \Mockery::mock(ImageInterface::class);
        $image->shouldReceive('driver')->andReturn($driver);
        $image->shouldReceive('insert')
            ->with($watermarkImage, 0, 0, 'center', 1)
            ->twice()
            ->andReturnSelf();

        $this->manipulator->setWatermarks(\Mockery::mock(FilesystemOperator::class, [
            'fileExists' => true,
            'read' => 'content',
        ]));

        $params = ['mark' => 'image.jpg', 'markpos' => 'center'];

        $this->assertSame($image, $this->manipulator->setParams($params + ['markpad' => '10'])->run($image));
        $this->assertSame($image, $this->manipulator->setParams($params + ['markx' => '10', 'marky' => '20'])->run($image));
    }

    public function testGetAlpha()
    {
        $this->assertSame(100, $this->manipulator->setParams(['markalpha' => 'invalid'])->getAlpha());
        $this->assertSame(100, $this->manipulator->setParams(['markalpha' => 255])->getAlpha());
        $this->assertSame(100, $this->manipulator->setParams(['markalpha' => -1])->getAlpha());
        $this->assertSame(65, $this->manipulator->setParams(['markalpha' => '65'])->getAlpha());
        $this->assertSame(65, $this->manipulator->setParams(['markalpha' => 65])->getAlpha());
    }
}
