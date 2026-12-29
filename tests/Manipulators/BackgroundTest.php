<?php

declare(strict_types=1);

namespace League\Glide\Manipulators;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ColorInterface;
use Intervention\Image\Interfaces\DriverInterface;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Origin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BackgroundTest extends TestCase
{
    private $manipulator;

    public function tearDown(): void
    {
        \Mockery::close();
    }

    public function testCreateInstance()
    {
        $this->assertInstanceOf(Background::class, new Background());
    }

    public function testRun()
    {
        $image = \Mockery::mock(ImageInterface::class, function ($mock) {
            $originMock = \Mockery::mock(Origin::class, ['mediaType' => 'image/jpeg']);

            $mock->shouldReceive('isAnimated')->andReturn(false)->once();
            $mock->shouldReceive('width')->andReturn(100)->once();
            $mock->shouldReceive('height')->andReturn(100)->once();
            $mock->shouldReceive('origin')->andReturn($originMock)->once();

            $mock->shouldReceive('driver')->andReturn(\Mockery::mock(DriverInterface::class, function ($mock) {
                $mock->shouldReceive('createImage')->with(100, 100)->andReturn(\Mockery::mock(ImageInterface::class, function ($mock) {
                    $mock->shouldReceive('fill')->with('rgba(0, 0, 0, 1)')->andReturn(\Mockery::mock(ImageInterface::class, function ($mock) {
                        $mock->shouldReceive('setOrigin')->withArgs(function ($arg1) {
                            return $arg1 instanceof Origin;
                        })->andReturn($mock)->once();
                        $mock->shouldReceive('insert')->andReturn($mock)->once();
                    }))->once();
                }))->once();
            }))->once();
        });

        $border = new Background();

        $this->assertInstanceOf(ImageInterface::class, $border->run($image));
        $this->assertInstanceOf(ImageInterface::class, $border->setParams(['bg' => 'black'])->run($image));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function driverProvider(): iterable
    {
        yield 'gd' => [GdDriver::class, 'gd'];
        yield 'imagick' => [ImagickDriver::class, 'imagick'];
        // The vips driver lives in the optional intervention/image-driver-vips package (installed in CI)
        yield 'vips' => ['Intervention\\Image\\Drivers\\Vips\\Driver', 'ffi'];
    }

    #[DataProvider('driverProvider')]
    public function testRunKeepsAnimation(string $driver, string $extension)
    {
        if (!class_exists($driver) || !extension_loaded($extension)) {
            $this->markTestSkipped(sprintf('The %s driver and the %s extension are required.', $driver, $extension));
        }

        $manager = ImageManager::usingDriver($driver);

        // Two frames, both transparent on the left, red or blue on the right
        $image = $manager->createImage(20, 10, function ($animation) use ($manager) {
            foreach (['ff0000', '0000ff'] as $color) {
                $animation->add($manager->createImage(20, 10)->insert($manager->createImage(10, 10)->fill($color), 10, 0));
            }
        });

        $image = (new Background())->setParams(['bg' => '00ff00'])->run($image);

        $hex = fn(ColorInterface $color): string => $color->toHex();

        $this->assertSame(['00ff00', '00ff00'], array_map($hex, $image->colorsAt(5, 5)->toArray()));
        $this->assertSame(['ff0000', '0000ff'], array_map($hex, $image->colorsAt(15, 5)->toArray()));
    }
}
