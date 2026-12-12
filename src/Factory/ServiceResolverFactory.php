<?php

declare(strict_types=1);

namespace Componenta\Http\Middleware\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Http\Middleware\Resolver\ServiceResolver;

final readonly class ServiceResolverFactory
{
    public function __invoke(ContainerValue $container): ServiceResolver
    {
        return new ServiceResolver($container->container);
    }
}
