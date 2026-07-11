<?php

declare(strict_types=1);

namespace yii\console;

use yii\base\Component;

class Controller extends Component
{
    public string $stdoutBuffer = '';
    public string $stderrBuffer = '';

    public function stdout(string $string): void
    {
        $this->stdoutBuffer .= $string;
    }

    public function stderr(string $string): void
    {
        $this->stderrBuffer .= $string;
    }
}
