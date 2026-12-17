<?php

namespace Flowly\Content;

use Flowly\Content\Response\Scene;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Keeps scene links (`links=1` requests) as strings where a Scene is expected.
 */
class SceneLinkDenormalizer implements DenormalizerInterface
{
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        return $data;
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return is_string($data) && $type === Scene::class;
    }

    public function getSupportedTypes(?string $format): array
    {
        // support depends on $data, so the result can't be cached per type
        return [Scene::class => false];
    }
}
