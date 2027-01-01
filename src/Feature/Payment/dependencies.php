<?php

declare(strict_types=1);

use League\Container\Container;
use Vizyon\Feature\Payment\Service\{PaymentGateway, StripeCheckout, StripeHttp};
use Vizyon\Testing\FakePaymentGateway;

return static function (Container $container): void {
    $container->addShared(PaymentGateway::class, function () use ($container): PaymentGateway {
        $settings = $container->get('settings');
        $stripe = $settings['stripe'] ?? ['secret' => '', 'webhook' => ''];
        // Without any key a development instance pays on a marked test page; production never does.
        if ($stripe['secret'] === '' && ($settings['debug'] ?? false)) return new FakePaymentGateway($settings['website_origin'] . $settings['base_path']);
        return new StripeCheckout($stripe['secret'], $stripe['webhook'], (new StripeHttp($stripe['secret']))(...));
    });
};
