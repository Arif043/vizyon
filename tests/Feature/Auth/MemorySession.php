<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/vendor/autoload.php';

// The double lives in src/Testing; tests keep using its short global name.
class_alias(\Vizyon\Testing\MemorySession::class, 'MemorySession');
