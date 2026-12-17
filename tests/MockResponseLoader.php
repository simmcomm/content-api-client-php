<?php

namespace Flowly\Content\ApiClientTest;

use RuntimeException;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Serves fixtures from tests/Resource and records every request it receives.
 *
 * @author Ivan Pepelko <ivan.pepelko@gmail.com>
 */
class MockResponseLoader
{
    public const ENDPOINT = 'https://api-content.flowly.com';
    public const SCENE_ID = '9fe133b0-daf3-49ab-a1db-dec10d038458';

    public const URL_SCENES = self::ENDPOINT . '/scenes?offset=0&limit=25&rating=%3E%3D1.0%20%3C%3D10.0&orderBy=added&orderDir=desc&links=0&videoResolution=1080&imageResolution=1080';
    public const URL_SCENES_LINKS = self::ENDPOINT . '/scenes?offset=0&limit=25&rating=%3E%3D1.0%20%3C%3D10.0&orderBy=added&orderDir=desc&links=1&videoResolution=1080&imageResolution=1080';
    public const URL_SCENE = self::ENDPOINT . '/scenes/' . self::SCENE_ID . '?imageResolution=1080&videoResolution=1080';
    public const URL_SUGGEST = self::ENDPOINT . '/scenes/' . self::SCENE_ID . '/suggest?minCount=0&limit=25&orderBy=added&orderDir=desc&links=0&videoResolution=1080&imageResolution=1080';
    public const URL_LANDING = self::ENDPOINT . '/scenes/landing?blockSize=25&blacklistedIncluded=0&orderBy=added&orderDir=desc&links=0&videoResolution=1080&imageResolution=1080';
    public const URL_ACTORS = self::ENDPOINT . '/actors';
    public const URL_CATEGORIES = self::ENDPOINT . '/categories';
    public const URL_RATING = self::ENDPOINT . '/rating/scene/user-1/' . self::SCENE_ID;

    private const MAP = [
        'GET ' . self::URL_SCENES => 'getScenes200.json',
        'GET ' . self::URL_SCENES_LINKS => 'getScenes200Links.json',
        'GET ' . self::URL_SCENE => 'getScene_9fe133b0-daf3-49ab-a1db-dec10d038458.json',
        'GET ' . self::URL_SUGGEST => 'getScenesSuggest.json',
        'GET ' . self::URL_LANDING => 'getLanding.json',
        'GET ' . self::URL_ACTORS => 'getActors.json',
        'GET ' . self::URL_CATEGORIES => 'getCategories.json',
        'POST ' . self::URL_RATING => 'postRating.json',
    ];

    /** @var list<array{method: string, url: string, options: array}> */
    public array $requests = [];

    /** @var array<string, array{0: string, 1: int}> */
    private array $overrides = [];

    public static function fixture(string $file): string
    {
        return file_get_contents(sprintf('%s/Resource/%s', __DIR__, $file));
    }

    /**
     * Decoded fixture with the `{{authalias}}` placeholder replaced, i.e. what the client should return.
     */
    public static function expected(string $file, string $authAlias): array
    {
        return json_decode(str_replace('{{authalias}}', $authAlias, self::fixture($file)), true);
    }

    public function respondWith(string $method, string $url, string $body, int $status): void
    {
        $this->overrides["$method $url"] = [$body, $status];
    }

    public function reset(string $method, string $url): void
    {
        unset($this->overrides["$method $url"]);
    }

    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];
        $key = "$method $url";

        if (array_key_exists($key, $this->overrides)) {
            [$body, $status] = $this->overrides[$key];

            return new MockResponse($body, ['http_code' => $status]);
        }

        if (!array_key_exists($key, self::MAP)) {
            throw new RuntimeException(sprintf('Mock response is not defined for "%s"', $key));
        }

        return new MockResponse(self::fixture(self::MAP[$key]));
    }
}
