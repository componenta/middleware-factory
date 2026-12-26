<?php

declare(strict_types=1);

namespace Componenta\Http\Middleware\Benchmarks;

use ArrayObject;
use Closure;
use Componenta\DI\CallableExecutorInterface;
use Componenta\Http\Middleware\MiddlewareFactory;
use Componenta\Http\Middleware\MiddlewareGroup;
use Componenta\Http\Middleware\Resolver\CallableResolver;
use Componenta\Http\Middleware\Resolver\CompositeResolver;
use Componenta\Http\Middleware\Resolver\ServiceResolver;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PhpBench\Attributes as Bench;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

#[Bench\BeforeMethods('setUp')]
#[Bench\Revs(1000)]
#[Bench\Iterations(5)]
final class MiddlewareFactoryBench
{
    private MiddlewareFactory $factory;
    private MiddlewareInterface $instance;
    private MiddlewareGroup $group;
    private Closure $callable;
    private MiddlewareInterface $adapted;
    private ServerRequestInterface $request;
    private RequestHandlerInterface $terminal;

    public function setUp(): void
    {
        $trace = new ArrayObject();
        $this->configureFixtures($trace);
        $this->verifyFixtures($trace);
        $this->configureFixtures(null);
    }

    private function configureFixtures(?ArrayObject $trace): void
    {
        $this->instance = new class($trace) implements MiddlewareInterface {
            public function __construct(private ?ArrayObject $trace) {}

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->trace?->append('process');

                return $handler->handle($request);
            }
        };
        $container = new class($this->instance, $trace) implements ContainerInterface {
            public function __construct(private MiddlewareInterface $middleware, private ?ArrayObject $trace) {}
            public function has(string $id): bool { return $id === 'middleware'; }
            public function get(string $id): mixed
            {
                $this->trace?->append('lookup:' . $id);

                return $this->middleware;
            }
        };
        // Isolate middleware factory costs from DI's independent benchmarks.
        $executor = new class implements CallableExecutorInterface {
            public function resolve(mixed $callable): callable { return $callable; }
            public function call(mixed $callable, array $params = []): mixed { return $callable(...array_values($params)); }
        };
        $this->factory = new MiddlewareFactory(new CompositeResolver(), new ServiceResolver($container), new CallableResolver($executor));
        $this->group = MiddlewareGroup::fromArray(array_fill(0, 20, 'middleware'));
        $this->callable = static function (ServerRequestInterface $request, RequestHandlerInterface $handler) use ($trace): ResponseInterface {
            $trace?->append('callable');

            return $handler->handle($request);
        };
        $this->adapted = $this->factory->createMiddleware($this->callable);
        $this->request = new ServerRequest('GET', '/');
        $this->terminal = new class($trace) implements RequestHandlerInterface {
            private ResponseInterface $response;
            public function __construct(private ?ArrayObject $trace) { $this->response = new Response(204); }
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->trace?->append('terminal');

                return $this->response;
            }
        };
    }

    public function benchExisting(): MiddlewareInterface { return $this->factory->createMiddleware($this->instance); }
    public function benchService(): MiddlewareInterface { return $this->factory->createMiddleware('middleware'); }
    public function benchCallable(): MiddlewareInterface { return $this->factory->createMiddleware($this->callable); }
    public function benchGroup(): MiddlewareInterface { return $this->factory->createMiddleware($this->group); }
    public function benchAdaptedInvocation(): ResponseInterface { return $this->adapted->process($this->request, $this->terminal); }

    private function verifyFixtures(ArrayObject $trace): void
    {
        $response = $this->terminal->handle($this->request);
        $trace->exchangeArray([]);
        if ($this->benchExisting() !== $this->instance || $trace->getArrayCopy() !== []) {
            throw new RuntimeException('An existing middleware must be returned directly.');
        }
        if ($this->benchService() !== $this->instance || $trace->getArrayCopy() !== ['lookup:middleware']) {
            throw new RuntimeException('The service benchmark must resolve the requested middleware once.');
        }

        $verify = static function (Closure $invoke, array $expected) use ($response, $trace): void {
            $trace->exchangeArray([]);
            if ($invoke() !== $response || $trace->getArrayCopy() !== $expected) {
                throw new RuntimeException('Unexpected middleware calls or terminal response.');
            }
        };
        $verify(fn () => $this->benchCallable()->process($this->request, $this->terminal), ['callable', 'terminal']);
        $verify($this->benchAdaptedInvocation(...), ['callable', 'terminal']);
        $verify(
            fn () => $this->benchGroup()->process($this->request, $this->terminal),
            [...array_fill(0, 20, 'lookup:middleware'), ...array_fill(0, 20, 'process'), 'terminal'],
        );
    }
}
