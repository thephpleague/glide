<?php

declare(strict_types=1);

namespace League\Glide\Urls;

use League\Glide\Signatures\Signature;
use PHPUnit\Framework\TestCase;

class UrlBuilderTest extends TestCase
{
    public function testCreateInstance()
    {
        $this->assertInstanceOf(UrlBuilder::class, new UrlBuilder());
    }

    public function testGetUrl()
    {
        $urlBuilder = new UrlBuilder('http://example.com');

        $this->assertEquals(
            'http://example.com/image.jpg?w=100',
            $urlBuilder->getUrl('image.jpg', ['w' => '100']),
        );
    }

    public function testGetUrlWithNoDomain()
    {
        $urlBuilder = new UrlBuilder();

        $this->assertEquals(
            '/image.jpg?w=100',
            $urlBuilder->getUrl('image.jpg', ['w' => '100']),
        );
    }

    public function testGetUrlWithDomainAndPort()
    {
        $urlBuilder = new UrlBuilder('http://localhost:8000');

        $this->assertEquals(
            'http://localhost:8000/image.jpg?w=100',
            $urlBuilder->getUrl('image.jpg', ['w' => '100']),
        );
    }

    public function testGetUrlWithProtocolRelativeDomain()
    {
        $urlBuilder = new UrlBuilder('//localhost:8000');

        $this->assertEquals(
            '//localhost:8000/image.jpg?w=100',
            $urlBuilder->getUrl('image.jpg', ['w' => '100']),
        );
    }

    public function testSetBaseUrlReplacesProtocolRelativeDomain()
    {
        $urlBuilder = new UrlBuilder('//example.com');
        $urlBuilder->setBaseUrl('https://example.org');

        $this->assertEquals('https://example.org/image.jpg', $urlBuilder->getUrl('image.jpg'));
    }

    public function testGetUrlWithToken()
    {
        $urlBuilder = new UrlBuilder('http://example.com', new Signature('example-sign-key'));

        $this->assertEquals(
            'http://example.com/image.jpg?w=100&s=e1b69d4b79ecf33283128819fd008906',
            $urlBuilder->getUrl('image.jpg', ['w' => '100']),
        );
    }

    public function testGetUrlWithSpecialCharactersInPath()
    {
        $urlBuilder = new UrlBuilder('http://example.com');

        $this->assertEquals(
            'http://example.com/Se%23ection_188.png?w=100',
            $urlBuilder->getUrl('Se#ection_188.png', ['w' => '100']),
        );

        $this->assertEquals(
            'http://example.com/my%20image%3F.jpg?w=100',
            $urlBuilder->getUrl('my image?.jpg', ['w' => '100']),
        );

        $this->assertEquals(
            'http://example.com/dir/sub%20image.png?w=100',
            $urlBuilder->getUrl('dir/sub image.png', ['w' => '100']),
        );
    }

    public function testGetUrlWithSpecialCharactersInPathAndToken()
    {
        $urlBuilder = new UrlBuilder('http://example.com', new Signature('example-sign-key'));

        // The signature is for the decoded path, as validated by request handlers
        $signature = (new Signature('example-sign-key'))->generateSignature('/my image.jpg', ['w' => '100']);

        $this->assertEquals(
            'http://example.com/my%20image.jpg?w=100&s=' . $signature,
            $urlBuilder->getUrl('my image.jpg', ['w' => '100']),
        );
    }

    public function testGetUrlWithUserInfoInBaseUrl()
    {
        $urlBuilder = new UrlBuilder('http://user:pass@example.com:8000/img');

        $this->assertEquals(
            'http://user:pass@example.com:8000/img/image.jpg?w=100',
            $urlBuilder->getUrl('image.jpg', ['w' => '100']),
        );
    }

    public function testGetInvalidUrl()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not a valid path.');

        $urlBuilder = new UrlBuilder(':80');
        $urlBuilder->getUrl('image.jpg');
    }
}
