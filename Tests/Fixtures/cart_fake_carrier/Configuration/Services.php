<?php

declare(strict_types=1);

use Extcode\Cart\Tests\Fixtures\ShippingLabel\FakeCarrier;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $containerConfigurator->services()
        ->set(FakeCarrier::class)
        ->autoconfigure()
        ->public()
    ;
};
