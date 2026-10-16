<?php

declare(strict_types=1);

use Vizyon\Feature\Media\Service\MediaStorage;
use Vizyon\Feature\Media\Service\MediaWorker;
use Vizyon\Core\ApplicationFactory;

require_once $GLOBALS['_composer_autoload_path'] ?? dirname(__DIR__) . '/vendor/autoload.php';
$container = ApplicationFactory::container(getcwd());
$lock = $container->get(MediaStorage::class)->workerLock();
$worker = $container->get(MediaWorker::class);
$worker->recover();
$once = in_array('--once', $argv ?? [], true);
$running = true;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = static function () use (&$running): void { $running = false; };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}
do {
    $worked = $worker->tick();
    if (!$worked && !$once) sleep(1);
} while (!$once && $running);
flock($lock, LOCK_UN);
fclose($lock);
