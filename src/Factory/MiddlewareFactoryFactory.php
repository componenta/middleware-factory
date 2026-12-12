<?php

declare(strict_types=1);

namespace Componenta\Http\Middleware\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Http\Middleware\MiddlewareFactory;
use Componenta\Http\Middleware\PipelineFactoryInterface;
use Componenta\Http\Middleware\Resolver\CallableResolver;
use Componenta\Http\Middleware\Resolver\MiddlewareResolverInterface;
use Componenta\Http\Middleware\Resolver\ServiceResolver;

final readonly class MiddlewareFactoryFactory
{
    public function __invoke(ContainerValue $container): MiddlewareFactory
    {
        return new MiddlewareFactory(
            $container->service(MiddlewareResolverInterface::class),
            $container->service(ServiceResolver::class),
            $container->service(CallableResolver::class),
            $container->service(PipelineFactoryInterface::class),
        );
    }
}
