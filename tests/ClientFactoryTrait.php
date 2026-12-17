<?php

namespace Flowly\Content\ApiClientTest;

use Flowly\Content\ContentApiClient;
use Flowly\Content\ContentApiClientInterface;
use Symfony\Component\HttpClient\MockHttpClient;

trait ClientFactoryTrait
{
    protected MockResponseLoader $responses;

    protected function createClient(?string $authAlias = 'TESTING'): ContentApiClientInterface
    {
        $this->responses = new MockResponseLoader();

        $client = new ContentApiClient('access', 'secret', 'portal.test', new MockHttpClient($this->responses));

        if ($authAlias !== null) {
            $client->setAuthAlias($authAlias);
        }

        return $client;
    }
}
