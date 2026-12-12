<?php

declare(strict_types=1);

namespace Componenta\Http\Middleware\Factory;

use Componenta\Config\ContainerValue;
use Componenta\DI\CallableExecutorInterface;
use Componenta\Http\Middleware\Resolver\CallableResolver;

final readonly class CallableResolverFactory
{
    public function __invoke(ContainerValue $container): CallableResolver
    {
        return new CallableResolver($container->service(CallableExecutorInterface::class));
    }
}
