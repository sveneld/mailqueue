<?php

declare(strict_types=1);

namespace yii\di;

class Instance
{
    public static function of(string $id): string
    {
        return $id;
    }

    public static function ensure(mixed $reference, string $type): object
    {
        if ($reference instanceof $type) {
            return $reference;
        }

        if (is_object($reference)) {
            throw new \RuntimeException(sprintf('Expected instance of %s, got %s.', $type, get_debug_type($reference)));
        }

        throw new \RuntimeException(sprintf('Unable to resolve reference of type %s in test stub.', $type));
    }
}
