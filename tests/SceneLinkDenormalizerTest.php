<?php

namespace Flowly\Content\ApiClientTest;

use Flowly\Content\Response\Descriptor;
use Flowly\Content\Response\Scene;
use Flowly\Content\SceneLinkDenormalizer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Flowly\Content\SceneLinkDenormalizer
 */
class SceneLinkDenormalizerTest extends TestCase
{
    /**
     * @dataProvider provideSupports
     *
     * @param mixed $data
     */
    public function testSupportsOnlySceneLinks($data, string $type, bool $expected): void
    {
        self::assertSame($expected, (new SceneLinkDenormalizer())->supportsDenormalization($data, $type, 'json'));
    }

    public static function provideSupports(): iterable
    {
        yield 'scene link' => ['https://api-content.flowly.com/scenes/x', Scene::class, true];
        yield 'scene object' => [['id' => 'x'], Scene::class, false];
        yield 'string for another type' => ['x', Descriptor::class, false];
    }

    public function testDenormalizeReturnsLinkUnchanged(): void
    {
        $link = 'https://api-content.flowly.com/scenes/x';

        self::assertSame($link, (new SceneLinkDenormalizer())->denormalize($link, Scene::class, 'json'));
    }
}
