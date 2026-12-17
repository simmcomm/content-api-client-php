<?php

namespace Flowly\Content\ApiClientTest;

use Flowly\Content\ContentApiClient;
use Flowly\Content\SceneLinkDenormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Constructor arguments and settings that {@see ContentApiClientTest} doesn't vary.
 */
#[CoversClass(ContentApiClient::class)]
#[UsesClass(SceneLinkDenormalizer::class)]
class ContentApiClientOptionsTest extends TestCase
{
    public function testDevUsesStagingEndpoint(): void
    {
        $responses = new MockResponseLoader();
        $client = new ContentApiClient('access', 'secret', 'portal.test', new MockHttpClient($responses), true);
        $client->setAuthAlias('TESTING');

        try {
            $client->getActors();
        } catch (\RuntimeException $e) {
            // no fixture for the staging URL, only the request matters
        }

        self::assertSame('https://api-staging-content.flowly.com/actors', $responses->requests[0]['url']);
    }

    public function testPortalIdentificationIsSentAsHeader(): void
    {
        $responses = new MockResponseLoader();
        $client = new ContentApiClient('access', 'secret', 'portal.example', new MockHttpClient($responses));

        $client->setAuthAlias('TESTING')->getActors();

        self::assertSame(['X-Portal-Id: portal.example'], $responses->requests[0]['options']['normalized_headers']['x-portal-id']);
    }

    public function testRequestsAreLogged(): void
    {
        $logger = new class extends AbstractLogger {
            public array $records = [];

            public function log($level, $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };

        $client = new ContentApiClient('access', 'secret', 'portal.test', new MockHttpClient(new MockResponseLoader()));
        $client->setLogger($logger);
        $client->setAuthAlias('TESTING')->getActors();

        self::assertCount(1, $logger->records);
        [$level, $message, $context] = $logger->records[0];
        self::assertSame('info', $level);
        self::assertSame('ContentApiClient: GET ' . MockResponseLoader::URL_ACTORS, $message);
        self::assertMatchesRegularExpression('/^\d+\.\d{3}$/', $context['benchmark']);
    }
}
