<?php

namespace Knuckles\Scribe\Extracting\Strategies\Metadata;

use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Scribe\Attributes\Authenticated;
use Knuckles\Scribe\Attributes\Deprecated;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Subgroup;
use Knuckles\Scribe\Attributes\Unauthenticated;
use Knuckles\Scribe\Extracting\ParamHelpers;
use Knuckles\Scribe\Extracting\Strategies\PhpAttributeStrategy;

/**
 * @extends PhpAttributeStrategy<Authenticated|Endpoint|Group|Subgroup>
 */
class GetFromMetadataAttributes extends PhpAttributeStrategy
{
    use ParamHelpers;

    protected static array $attributeNames = [
        Group::class,
        Subgroup::class,
        Endpoint::class,
        Authenticated::class,
        Unauthenticated::class,
        Deprecated::class,
    ];

    protected function extractFromAttributes(
        ExtractedEndpointData $endpointData,
        array $attributesOnMethod,
        array $attributesOnFormRequest = [],
        array $attributesOnController = [],
    ): ?array {
        $metadata = [
            'groupName' => '',
            'groupDescription' => '',
            'subgroup' => '',
            'subgroupDescription' => '',
            'title' => '',
            'description' => '',
        ];

        // PHP's native attribute goes first, so that Scribe's own attributes can override it.
        if (($deprecated = $this->getNativeDeprecation($endpointData->method)) !== null) {
            $metadata['deprecated'] = $deprecated;
        }

        foreach ([...$attributesOnController, ...$attributesOnFormRequest, ...$attributesOnMethod] as $attributeInstance) {
            $metadata = array_merge($metadata, $attributeInstance->toArray());
        }

        return $metadata;
    }

    /**
     * Reads the arguments instead of instantiating, since the \Deprecated class only exists from PHP 8.4.
     */
    protected function getNativeDeprecation(\ReflectionFunctionAbstract $method): bool|string|null
    {
        $attribute = $method->getAttributes(\Deprecated::class)[0] ?? null;

        if ($attribute === null) {
            return null;
        }

        $arguments = $attribute->getArguments();
        $message = $arguments['message'] ?? $arguments[0] ?? null;
        $since = $arguments['since'] ?? $arguments[1] ?? null;

        if ($since !== null) {
            $since = "since {$since}";

            return $message === null ? $since : "{$message} ({$since})";
        }

        return $message ?? true;
    }
}
