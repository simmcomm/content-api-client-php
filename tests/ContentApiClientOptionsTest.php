<?php

namespace Flowly\Content\ApiClientTest;

use Flowly\Content\ContentApiClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\MockHttpClient;

/**
 * Constructor arguments and settings that {@see ContentApiClientTest} doesn't vary.
 *
 * @covers \Flowly\Content\ContentApiClient
 * @uses \Flowly\Content\SceneLinkDenormalizer
 */
class ContentApiClientOptionsTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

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

    public function testMissingPortalIdentificationIsDeprecatedAndFallsBackToHttpHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'portal.example';
        $responses = new MockResponseLoader();

        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations) {
            $deprecations[] = [$level, $message];

            return true;
        });
        try {
            $client = new ContentApiClient('access', 'secret', null, new MockHttpClient($responses));
        } finally {
            restore_error_handler();
        }

        // other deprecations (e.g. from symfony/validator) depend on the installed versions
        $deprecations = array_values(array_filter($deprecations, static fn(array $d) => strpos($d[1], '$portalIdentification') !== false));
        self::assertCount(1, $deprecations);
        self::assertSame(E_USER_DEPRECATED, $deprecations[0][0]);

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
