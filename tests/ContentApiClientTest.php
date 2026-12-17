<?php

namespace Flowly\Content\ApiClientTest;

use Flowly\Content\ContentApiClient;
use Flowly\Content\Request\GetSceneRequest;
use Flowly\Content\Request\GetSceneSuggestRequest;
use Flowly\Content\Request\GetScenesLandingRequest;
use Flowly\Content\Request\GetScenesRequest;
use Flowly\Content\Request\PostRatingRequest;
use Flowly\Content\ResponseAuthAliasPostProcessor;
use Flowly\Content\Response\Block;
use Flowly\Content\Response\Descriptor;
use Flowly\Content\Response\GetScenesResponse;
use Flowly\Content\Response\Scene;
use Flowly\Content\Response\Videos;
use Flowly\Content\SceneLinkDenormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Runs every public client method against recorded API responses and checks both the request that was sent and
 * the fully deserialized response. {@see CachingContentApiClientTest} runs the same tests through the cache.
 */
#[CoversClass(ContentApiClient::class)]
#[CoversClass(SceneLinkDenormalizer::class)]
#[CoversClass(ResponseAuthAliasPostProcessor::class)]
class ContentApiClientTest extends TestCase
{
    use ClientFactoryTrait;

    public function testGetScenes(): void
    {
        $response = $this->createClient()->getScenes(new GetScenesRequest());

        $this->assertRequest('GET', MockResponseLoader::URL_SCENES);
        self::assertInstanceOf(GetScenesResponse::class, $response);
        self::assertScenes(MockResponseLoader::expected('getScenes200.json', 'TESTING'), $response);
        self::assertCount(25, $response->scenes);
    }

    public function testGetScenesLinks(): void
    {
        $response = $this->createClient()->getScenes((new GetScenesRequest())->setLinks(true));

        $this->assertRequest('GET', MockResponseLoader::URL_SCENES_LINKS);
        $expected = MockResponseLoader::expected('getScenes200Links.json', 'TESTING');
        self::assertNull($response->error);
        self::assertSame($expected['count'], $response->count);
        self::assertSame($expected['scenes'], $response->scenes);
    }

    public function testGetScene(): void
    {
        $response = $this->createClient()->getScene(new GetSceneRequest(MockResponseLoader::SCENE_ID));

        $this->assertRequest('GET', MockResponseLoader::URL_SCENE);
        $expected = MockResponseLoader::expected('getScene_9fe133b0-daf3-49ab-a1db-dec10d038458.json', 'TESTING');
        self::assertNull($response->error);
        self::assertScene($expected['scene'], $response->scene);
        self::assertSame(MockResponseLoader::SCENE_ID, $response->scene->id);
    }

    public function testGetScenesSuggest(): void
    {
        $response = $this->createClient()->getScenesSuggest(new GetSceneSuggestRequest(MockResponseLoader::SCENE_ID));

        $this->assertRequest('GET', MockResponseLoader::URL_SUGGEST);
        self::assertInstanceOf(GetScenesResponse::class, $response);
        self::assertScenes(MockResponseLoader::expected('getScenesSuggest.json', 'TESTING'), $response);
        self::assertCount(3, $response->scenes);
    }

    public function testGetScenesLanding(): void
    {
        $response = $this->createClient()->getScenesLanding(new GetScenesLandingRequest());

        $this->assertRequest('GET', MockResponseLoader::URL_LANDING);
        $expected = MockResponseLoader::expected('getLanding.json', 'TESTING');
        self::assertNull($response->error);
        self::assertCount(count($expected['blocks']), $response->blocks);
        self::assertContainsOnlyInstancesOf(Block::class, $response->blocks);

        foreach ($expected['blocks'] as $i => $block) {
            self::assertSame($block['description'], $response->blocks[$i]->description);
            self::assertCount(count($block['scenes']), $response->blocks[$i]->scenes);
            foreach ($block['scenes'] as $j => $scene) {
                self::assertScene($scene, $response->blocks[$i]->scenes[$j]);
            }
        }
    }

    public function testGetActors(): void
    {
        $response = $this->createClient()->getActors();

        $this->assertRequest('GET', MockResponseLoader::URL_ACTORS);
        $expected = MockResponseLoader::expected('getActors.json', 'TESTING');
        self::assertNull($response->error);
        self::assertContainsOnlyInstancesOf(Descriptor::class, $response->actors);
        self::assertSame($expected['actors'], self::toArray($response->actors));
    }

    public function testGetCategories(): void
    {
        $response = $this->createClient()->getCategories();

        $this->assertRequest('GET', MockResponseLoader::URL_CATEGORIES);
        $expected = MockResponseLoader::expected('getCategories.json', 'TESTING');
        self::assertNull($response->error);
        self::assertContainsOnlyInstancesOf(Descriptor::class, $response->categories);
        self::assertSame($expected['categories'], self::toArray($response->categories));
    }

    public function testSubmitRating(): void
    {
        $response = $this->createClient()->submitRating(
            new PostRatingRequest('scene', 'user-1', MockResponseLoader::SCENE_ID, 4)
        );

        $request = $this->assertRequest('POST', MockResponseLoader::URL_RATING);
        self::assertSame('4', $request['options']['body']);
        self::assertNull($response->error);
    }

    /**
     * orderDir is only sent when it was set, otherwise the server's default for orderBy applies.
     */
    public function testOrderDirIsOnlySentWhenSet(): void
    {
        $client = $this->createClient();
        $byName = MockResponseLoader::ENDPOINT . '/scenes?offset=0&limit=25&rating=%3E%3D1.0%20%3C%3D10.0&orderBy=name&links=0&videoResolution=1080&imageResolution=1080';
        $byNameDesc = MockResponseLoader::ENDPOINT . '/scenes?offset=0&limit=25&rating=%3E%3D1.0%20%3C%3D10.0&orderBy=name&orderDir=desc&links=0&videoResolution=1080&imageResolution=1080';
        $this->responses->respondWith('GET', $byName, '{"error":null,"count":0,"scenes":[]}', 200);
        $this->responses->respondWith('GET', $byNameDesc, '{"error":null,"count":0,"scenes":[]}', 200);

        $client->getScenes((new GetScenesRequest())->setOrderBy('name'));
        $client->getScenes((new GetScenesRequest())->setOrderBy('name')->setOrderDir('desc'));

        self::assertSame([$byName, $byNameDesc], array_column($this->responses->requests, 'url'));
    }

    public function testRequestHeaders(): void
    {
        $this->createClient()->getActors();

        $headers = $this->responses->requests[0]['options']['normalized_headers'];
        self::assertSame(['Authorization: Basic ' . base64_encode('access:secret')], $headers['authorization']);
        self::assertSame(['Accept: application/json'], $headers['accept']);
        self::assertSame(['X-Portal-Id: portal.test'], $headers['x-portal-id']);
        self::assertSame([sprintf('User-Agent: ContentApiClient(%s)', gethostname())], $headers['user-agent']);
    }

    public function testErrorResponseIsDeserialized(): void
    {
        $client = $this->createClient();
        $this->responses->respondWith('GET', MockResponseLoader::URL_SCENES, '{"error":"Whoops...","scenes":[]}', 500);

        $response = $client->getScenes(new GetScenesRequest());

        self::assertSame('Whoops...', $response->error);
        self::assertSame(0, $response->count);
        self::assertSame([], $response->scenes);
    }

    #[DataProvider('provideRequestMethods')]
    public function testRequestWithoutAuthAliasIsRejected(callable $call): void
    {
        $client = $this->createClient(null);

        try {
            $call($client);
            self::fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            self::assertStringContainsString('authAlias must be provided', $e->getMessage());
        }

        self::assertSame([], $this->responses->requests);
    }

    public static function provideRequestMethods(): iterable
    {
        yield 'getScenes' => [static fn($c) => $c->getScenes(new GetScenesRequest())];
        yield 'getScene' => [static fn($c) => $c->getScene(new GetSceneRequest(MockResponseLoader::SCENE_ID))];
        yield 'getScenesSuggest' => [static fn($c) => $c->getScenesSuggest(new GetSceneSuggestRequest(MockResponseLoader::SCENE_ID))];
        yield 'getScenesLanding' => [static fn($c) => $c->getScenesLanding(new GetScenesLandingRequest())];
        yield 'getActors' => [static fn($c) => $c->getActors()];
        yield 'getCategories' => [static fn($c) => $c->getCategories()];
        yield 'submitRating' => [static fn($c) => $c->submitRating(new PostRatingRequest('scene', 'user-1', MockResponseLoader::SCENE_ID, 4))];
    }

    /**
     * Asserts that exactly one request was sent, and returns it.
     */
    protected function assertRequest(string $method, string $url): array
    {
        self::assertCount(1, $this->responses->requests);
        $request = $this->responses->requests[0];
        self::assertSame($method, $request['method']);
        self::assertSame($url, $request['url']);

        return $request;
    }

    protected static function assertScenes(array $expected, GetScenesResponse $response): void
    {
        self::assertNull($response->error);
        self::assertSame($expected['count'], $response->count);
        self::assertCount(count($expected['scenes']), $response->scenes);
        foreach ($expected['scenes'] as $i => $scene) {
            self::assertScene($scene, $response->scenes[$i]);
        }
    }

    protected static function assertScene(array $expected, mixed $actual): void
    {
        self::assertInstanceOf(Scene::class, $actual);
        self::assertInstanceOf(Videos::class, $actual->videos);
        // assertEquals, because JSON doesn't keep the int/float difference (e.g. "rating": 0)
        self::assertEquals($expected, self::toArray($actual));
        self::assertStringNotContainsString('{{authalias}}', json_encode($actual));
    }

    protected static function toArray(object|array $value): array
    {
        return json_decode(json_encode($value), true);
    }
}
