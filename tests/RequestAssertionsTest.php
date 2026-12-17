<?php

namespace Flowly\Content\ApiClientTest;

use Flowly\Content\ContentApiClient;
use Flowly\Content\ContentApiClientInterface;
use Flowly\Content\Request\GetSceneRequest;
use Flowly\Content\Request\GetSceneSuggestRequest;
use Flowly\Content\Request\GetScenesLandingRequest;
use Flowly\Content\Request\GetScenesRequest;
use Flowly\Content\Request\PostRatingRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Invalid requests are rejected with the first constraint violation's message, before anything is sent.
 */
#[CoversClass(ContentApiClient::class)]
class RequestAssertionsTest extends TestCase
{
    use ClientFactoryTrait;

    #[DataProvider('provideInvalidRequests')]
    public function testInvalidRequestIsRejected(callable $call, string $message): void
    {
        $client = $this->createClient();

        try {
            $call($client);
            self::fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $e) {
            self::assertSame($message, $e->getMessage());
        }

        self::assertSame([], $this->responses->requests);
    }

    public static function provideInvalidRequests(): iterable
    {
        $id = MockResponseLoader::SCENE_ID;

        yield 'getScenes limit' => [
            static fn(ContentApiClientInterface $c) => $c->getScenes((new GetScenesRequest())->setLimit(-1)),
            "Query parameter 'limit' must be positive.",
        ];
        yield 'getScene id' => [
            static fn(ContentApiClientInterface $c) => $c->getScene(new GetSceneRequest('not-a-uuid')),
            "Parameter 'id' must be valid uuid.",
        ];
        yield 'getScenesSuggest id' => [
            static fn(ContentApiClientInterface $c) => $c->getScenesSuggest(new GetSceneSuggestRequest('not-a-uuid')),
            "Parameter 'id' must be valid uuid.",
        ];
        yield 'getScenesLanding blockSize' => [
            static fn(ContentApiClientInterface $c) => $c->getScenesLanding((new GetScenesLandingRequest())->setBlockSize(-1)),
            "Query parameter 'blockSize' must be in range from 1 to 30.",
        ];
        yield 'submitRating rating' => [
            static fn(ContentApiClientInterface $c) => $c->submitRating(new PostRatingRequest('scene', 'user-1', $id, 9)),
            "Parameter 'rating' must be <= 5.",
        ];
    }

    public function testInvalidResolutionIsRejected(): void
    {
        $client = $this->createClient();

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('imageResolution');

        $client->getScene((new GetSceneRequest(MockResponseLoader::SCENE_ID))->setImageResolution(666));
    }
}
