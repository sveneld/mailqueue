<?php

declare(strict_types=1);

namespace yii\base;

class BaseObject
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [])
    {
        foreach ($config as $property => $value) {
            $this->{$property} = $value;
        }

        $this->init();
    }

    public function init(): void
    {
    }
}
