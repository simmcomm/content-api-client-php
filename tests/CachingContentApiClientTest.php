<?php

namespace Flowly\Content\ApiClientTest;

use Flowly\Content\CachingContentApiClient;
use Flowly\Content\ContentApiClient;
use Flowly\Content\ContentApiClientInterface;
use Flowly\Content\Request\GetSceneRequest;
use Flowly\Content\Request\GetSceneSuggestRequest;
use Flowly\Content\Request\GetScenesLandingRequest;
use Flowly\Content\Request\GetScenesRequest;
use Flowly\Content\Request\PostRatingRequest;
use Flowly\Content\ResponseAuthAliasPostProcessor;
use Flowly\Content\SceneLinkDenormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Runs all of {@see ContentApiClientTest} through the cache, plus cache-specific tests.
 */
#[CoversClass(ContentApiClient::class)]
#[CoversClass(CachingContentApiClient::class)]
#[CoversClass(SceneLinkDenormalizer::class)]
#[CoversClass(ResponseAuthAliasPostProcessor::class)]
class CachingContentApiClientTest extends ContentApiClientTest
{
    protected function createClient(?string $authAlias = 'TESTING'): ContentApiClientInterface
    {
        return new CachingContentApiClient(parent::createClient($authAlias), new ArrayAdapter());
    }

    #[DataProvider('provideCachedMethods')]
    public function testRepeatedCallIsServedFromCache(callable $call): void
    {
        $client = $this->createClient();

        $first = $call($client);
        $second = $call($client);

        self::assertCount(1, $this->responses->requests);
        self::assertEquals($first, $second);
    }

    public static function provideCachedMethods(): iterable
    {
        yield 'getScenes' => [static fn($c) => $c->getScenes(new GetScenesRequest())];
        yield 'getScene' => [static fn($c) => $c->getScene(new GetSceneRequest(MockResponseLoader::SCENE_ID))];
        yield 'getScenesSuggest' => [static fn($c) => $c->getScenesSuggest(new GetSceneSuggestRequest(MockResponseLoader::SCENE_ID))];
        yield 'getScenesLanding' => [static fn($c) => $c->getScenesLanding(new GetScenesLandingRequest())];
        yield 'getActors' => [static fn($c) => $c->getActors()];
        yield 'getCategories' => [static fn($c) => $c->getCategories()];
    }

    public function testDifferentRequestsAreCachedSeparately(): void
    {
        $client = $this->createClient();

        $scenes = $client->getScenes(new GetScenesRequest());
        $links = $client->getScenes((new GetScenesRequest())->setLinks(true));
        $client->getScenes(new GetScenesRequest());
        $client->getScenes((new GetScenesRequest())->setLinks(true));
        $client->getActors();
        $client->getCategories();

        self::assertCount(4, $this->responses->requests);
        self::assertNotEquals($scenes->scenes, $links->scenes);
    }

    public function testRatingIsNeverCached(): void
    {
        $client = $this->createClient();
        $request = new PostRatingRequest('scene', 'user-1', MockResponseLoader::SCENE_ID, 4);

        $client->submitRating($request);
        $client->submitRating($request);

        self::assertCount(2, $this->responses->requests);
    }

    public function testErrorResponseIsNotCached(): void
    {
        $client = $this->createClient();
        $this->responses->respondWith('GET', MockResponseLoader::URL_SCENES, '{"error":"Whoops...","scenes":[]}', 500);

        self::assertSame('Whoops...', $client->getScenes(new GetScenesRequest())->error);

        $this->responses->reset('GET', MockResponseLoader::URL_SCENES);
        self::assertNull($client->getScenes(new GetScenesRequest())->error);
        self::assertNull($client->getScenes(new GetScenesRequest())->error);

        self::assertCount(2, $this->responses->requests);
    }

    /**
     * Cached responses are shared between users, so the auth alias is put into the video links after reading the
     * cache, never before writing it.
     */
    public function testCachedResponseGetsCurrentAuthAlias(): void
    {
        $client = $this->createClient('ALICE');

        $alice = $client->getScenes(new GetScenesRequest());
        $client->setAuthAlias('BOB');
        $bob = $client->getScenes(new GetScenesRequest());

        self::assertCount(1, $this->responses->requests);
        self::assertScenes(MockResponseLoader::expected('getScenes200.json', 'ALICE'), $alice);
        self::assertScenes(MockResponseLoader::expected('getScenes200.json', 'BOB'), $bob);
    }

    public function testCachedLandingAndSceneGetCurrentAuthAlias(): void
    {
        $client = $this->createClient('ALICE');
        $client->getScenesLanding(new GetScenesLandingRequest());
        $client->getScene(new GetSceneRequest(MockResponseLoader::SCENE_ID));

        $client->setAuthAlias('BOB');
        $landing = $client->getScenesLanding(new GetScenesLandingRequest());
        $scene = $client->getScene(new GetSceneRequest(MockResponseLoader::SCENE_ID));

        self::assertCount(2, $this->responses->requests);
        $expectedLanding = MockResponseLoader::expected('getLanding.json', 'BOB');
        self::assertScene($expectedLanding['blocks'][0]['scenes'][0], $landing->blocks[0]->scenes[0]);
        $expectedScene = MockResponseLoader::expected('getScene_9fe133b0-daf3-49ab-a1db-dec10d038458.json', 'BOB');
        self::assertScene($expectedScene['scene'], $scene->scene);
    }
}
