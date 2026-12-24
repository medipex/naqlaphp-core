<?php
declare(strict_types=1);

namespace NaqlaPHP\Http;

use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use mysqli;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function FastRoute\simpleDispatcher;

final class Application
{
    private Dispatcher $dispatcher;

    /** @var array<string, true> */
    private array $registeredEndpoints = [];

    /**
     * @param array<string, mixed> $config
     * @param list<array{0: list<string>, 1: string, 2: string}> $routes
     */
    public function __construct(
        private readonly mysqli $db,
        private readonly array $config,
        private readonly string $baseDir,
        array $routes,
    ) {
        $this->dispatcher = simpleDispatcher(function (RouteCollector $collector) use ($routes): void {
            foreach ($routes as $route) {
                [$methods, $path, $file] = $route;
                $this->validateRoute($methods, $path, $file);
                $collector->addRoute($methods, $path, $file);

                $endpoint = explode('/', trim($path, '/'))[0] ?? '';
                if ($endpoint !== '') {
                    $this->registeredEndpoints[$endpoint] = true;
                }
            }
        });
    }

    public function handle(Request $request): Response
    {
        $rawPath = $this->normalizePath($request->getPathInfo());
        $routePath = rawurldecode($rawPath);
        $method = strtoupper($request->getMethod());

        // The previous route scripts rejected HEAD. FastRoute falls back from
        // HEAD to GET automatically, so dispatch with a sentinel to preserve
        // the established method contract until HEAD is explicitly introduced.
        $dispatchMethod = $method === Request::METHOD_HEAD ? '__HEAD__' : $method;
        $routeInfo = $this->dispatcher->dispatch($dispatchMethod, $routePath);

        if ($routeInfo[0] === Dispatcher::NOT_FOUND) {
            return ApiResponse::json([
                'error' => $this->isRegisteredEndpoint($routePath)
                    ? 'Endpoint not found'
                    : 'Route not found',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($routeInfo[0] === Dispatcher::METHOD_NOT_ALLOWED) {
            /** @var list<string> $allowedMethods */
            $allowedMethods = array_values(array_unique($routeInfo[1]));

            return ApiResponse::json(
                ['error' => 'Method not allowed'],
                Response::HTTP_METHOD_NOT_ALLOWED,
                ['Allow' => implode(', ', $allowedMethods)],
            );
        }

        /** @var string $routeFile */
        $routeFile = $routeInfo[1];
        /** @var array<string, string> $routeParameters */
        $routeParameters = $routeInfo[2];

        foreach ($routeParameters as $name => $value) {
            $request->attributes->set($name, $value);
        }

        return $this->runRoute($routeFile, $request);
    }

    /**
     * @param list<string> $methods
     */
    private function validateRoute(array $methods, string $path, string $file): void
    {
        if ($methods === []) {
            throw new RuntimeException('Route must declare at least one HTTP method: ' . $path);
        }

        if ($path === '' || $path[0] !== '/') {
            throw new RuntimeException('Route path must start with a slash: ' . $path);
        }

        $absoluteFile = $this->resolveRouteFile($file);
        if (!is_file($absoluteFile)) {
            throw new RuntimeException('Route file does not exist: ' . $file);
        }
    }

    private function resolveRouteFile(string $file): string
    {
        return rtrim($this->baseDir, '/\\') . '/' . ltrim($file, '/\\');
    }

    private function runRoute(string $routeFile, Request $request): Response
    {
        $absoluteFile = $this->resolveRouteFile($routeFile);
        $method = strtoupper($request->getMethod());
        $query = $request->query->all();
        $form = $request->request->all();
        $uploadedFiles = UploadedFiles::legacy($request);
        $db = $this->db;
        $config = $this->config;

        RequestContext::set($request);
        $bufferLevel = ob_get_level();
        ob_start();

        try {
            $result = require $absoluteFile;
            $output = (string) ob_get_clean();

            if ($result instanceof Response) {
                return $result;
            }

            if ($output !== '') {
                error_log('Discarded direct output from route: ' . $routeFile);
            }

            throw new RuntimeException('Route did not produce a response: ' . $routeFile);
        } catch (ResponseSignal $signal) {
            $this->cleanOutputBuffers($bufferLevel);
            $this->rollbackOpenTransaction();

            return $signal->response();
        } catch (Throwable $throwable) {
            $this->cleanOutputBuffers($bufferLevel);
            $this->rollbackOpenTransaction();

            throw $throwable;
        } finally {
            RequestContext::clear();
        }
    }

    private function rollbackOpenTransaction(): void
    {
        try {
            // mysqli has no public in-transaction query. rollback() is harmless
            // after a commit or when no transaction is active, and protects old
            // early-response paths that previously relied on connection teardown.
            $this->db->rollback();
        } catch (Throwable $throwable) {
            error_log('Route transaction cleanup failed: ' . $throwable->getMessage());
        }
    }

    private function cleanOutputBuffers(int $targetLevel): void
    {
        while (ob_get_level() > $targetLevel) {
            ob_end_clean();
        }
    }

    private function normalizePath(string $path): string
    {
        if ($path === '' || $path === '/') {
            return '/';
        }

        return '/' . trim($path, '/');
    }

    private function isRegisteredEndpoint(string $path): bool
    {
        $endpoint = explode('/', trim($path, '/'))[0] ?? '';

        return isset($this->registeredEndpoints[$endpoint]);
    }
}
