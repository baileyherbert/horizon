<?php

use Horizon\Http\Exception\HttpResponseException;
use Horizon\Http\Kernel;
use Horizon\Http\Middleware;
use Horizon\Http\Request;
use Horizon\Http\Response;
use Horizon\Routing\RouteLoader;
use Horizon\Routing\Router;
use PHPUnit\Framework\TestCase;

class MiddlewareTest extends TestCase
{
    private function dispatch($controller, $handler = null)
    {
        $router = new Router();
        $router->createMiddleware([
            DefaultAfterMiddleware::class,
            InheritedAfterMiddleware::class,
            RegularAfterMiddleware::class,
            FatalAfterMiddleware::class,
            PostAfterMiddleware::class
        ]);
        $router->createGetRoute('/', $controller);
        if ($handler) {
            $router->setExceptionHandler($handler);
        }

        // Isolate the route table and avoid sending a response or exiting the test runner.
        $kernel = new MiddlewareTestKernel();
        $request = new ReflectionProperty(Kernel::class, 'request');
        $response = new ReflectionProperty(Kernel::class, 'response');
        $table = new ReflectionProperty(RouteLoader::class, 'router');
        if (PHP_VERSION_ID < 80100) {
            $request->setAccessible(true);
            $response->setAccessible(true);
            $table->setAccessible(true);
        }
        $request->setValue($kernel, Request::create('/'));
        $response->setValue($kernel, new Response());
        $original = $table->getValue();
        $table->setValue(null, $router);
        DefaultAfterMiddleware::$calls = [];
        try {
            $kernel->execute();
        }
        finally {
            $table->setValue(null, $original);
        }
    }

    public function testSuccessStillRunsEveryMatchingMiddleware()
    {
        $this->dispatch(function () {});
        $this->assertSame([
            DefaultAfterMiddleware::class, InheritedAfterMiddleware::class,
            RegularAfterMiddleware::class, FatalAfterMiddleware::class
        ], DefaultAfterMiddleware::$calls);
    }

    public function testAfterErrorsRunsBeforeTheRouteExceptionHandler()
    {
        $this->dispatch(function () {
            throw new HttpResponseException(403, 'Forbidden');
        }, function (HttpResponseException $exception) {
            DefaultAfterMiddleware::$calls[] = $exception->getCode();
        });

        $this->assertSame([
            InheritedAfterMiddleware::class, RegularAfterMiddleware::class, 403
        ], DefaultAfterMiddleware::$calls);
    }

    public function testAnUnhandledExceptionStillPropagates()
    {
        $original = new RuntimeException('controller');
        try {
            $this->dispatch(function () use ($original) {
                throw $original;
            });
            $this->fail('Expected a controller exception');
        }
        catch (RuntimeException $error) {
            $this->assertSame($original, $error);
        }
        $this->assertSame([
            InheritedAfterMiddleware::class, RegularAfterMiddleware::class
        ], DefaultAfterMiddleware::$calls);
    }

    public function testFatalOverrideAndFallback()
    {
        if (PHP_VERSION_ID < 70000) {
            $this->markTestSkipped('PHP 7 introduced throwable engine errors.');
        }
        $original = new Error('controller');
        try {
            $this->dispatch(function () use ($original) {
                throw $original;
            });
            $this->fail('Expected an engine error');
        }
        catch (Error $error) {
            $this->assertSame($original, $error);
        }
        $this->assertSame([
            InheritedAfterMiddleware::class, FatalAfterMiddleware::class
        ], DefaultAfterMiddleware::$calls);
    }

    public function testFailureInAfterOnlyRunsPendingHooksWithCurrentAttributes()
    {
        try {
            $this->dispatch(function (Request $request) {
                $request->attributes->set('label', 'updated');
            });
            $this->fail('Expected the after hook to throw');
        }
        catch (RuntimeException $error) {
            $this->assertSame('after', $error->getMessage());
        }
        $this->assertSame([
            DefaultAfterMiddleware::class, InheritedAfterMiddleware::class,
            RegularAfterMiddleware::class, 'updated'
        ], DefaultAfterMiddleware::$calls);
    }
}

class MiddlewareTestKernel extends Kernel
{
    public function close($skipErrorPage = false) {}
}

class DefaultAfterMiddleware extends Middleware
{
    public static $calls = [];

    public function afterExecute(Request $request, Response $response, $label = null)
    {
        self::$calls[] = get_class($this);
        if ($label !== null) {
            if (get_class($this) === InheritedAfterMiddleware::class) {
                throw new RuntimeException('after');
            }
            if ($this instanceof RegularAfterMiddleware) {
                self::$calls[] = $label;
            }
        }
    }
}

class InheritedAfterMiddleware extends DefaultAfterMiddleware
{
    protected $afterErrors = true;
}

class RegularAfterMiddleware extends InheritedAfterMiddleware
{
    protected $afterFatalErrors = false;
}

class FatalAfterMiddleware extends DefaultAfterMiddleware
{
    protected $afterFatalErrors = true;
}

class PostAfterMiddleware extends InheritedAfterMiddleware
{
    public $methods = ['POST'];
}
