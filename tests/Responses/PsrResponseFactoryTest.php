<?php

declare(strict_types=1);

namespace League\Glide\Responses;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

class PsrResponseFactoryTest extends TestCase
{
    public function testCreateInstance()
    {
        $response = \Mockery::mock('Psr\Http\Message\ResponseInterface');
        $streamCallback = function () {};

        $this->assertInstanceOf(
            PsrResponseFactory::class,
            new PsrResponseFactory($response, $streamCallback),
        );
    }

    public function testCreate()
    {
        $response = \Mockery::mock('Psr\Http\Message\ResponseInterface', function ($mock) {
            $mock->shouldReceive('withBody')->andReturn($mock)->once();
            $mock->shouldReceive('withHeader')->andReturn($mock)->times(4);
        });

        $streamCallback = function ($stream) {
            return $stream;
        };

        $cache = \Mockery::mock('League\Flysystem\FilesystemOperator', function ($mock) {
            $mock->shouldReceive('mimeType')->andReturn('image/jpeg');
            $mock->shouldReceive('fileSize')->andReturn(0);
            $mock->shouldReceive('readStream')->andReturn(
                \Mockery::mock('Psr\Http\Message\StreamInterface'),
            );
        });

        $factory = new PsrResponseFactory($response, $streamCallback);

        $this->assertInstanceOf(
            ResponseInterface::class,
            $factory->create($cache, 'image.jpg'),
        );
    }

    public function testExpiresHeaderIsInGmt()
    {
        $headers = [];

        $response = \Mockery::mock(ResponseInterface::class);
        $response->shouldReceive('withBody')->andReturnSelf();
        $response->shouldReceive('withHeader')->andReturnUsing(
            function (string $name, string $value) use ($response, &$headers) {
                $headers[$name] = $value;

                return $response;
            },
        );

        $cache = \Mockery::mock('League\Flysystem\FilesystemOperator', [
            'mimeType' => 'image/jpeg',
            'fileSize' => 0,
            'readStream' => \Mockery::mock('Psr\Http\Message\StreamInterface'),
        ]);

        $timezone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        try {
            (new PsrResponseFactory($response, fn($stream) => $stream))->create($cache, 'image.jpg');
            $expected = strtotime('+1 year');
        } finally {
            date_default_timezone_set($timezone);
        }

        $this->assertEqualsWithDelta($expected, strtotime($headers['Expires']), 5);
    }
}
