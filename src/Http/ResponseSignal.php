<?php
declare(strict_types=1);

namespace NaqlaPHP\Http;

use Error;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends a legacy transaction script without terminating the PHP process.
 *
 * This deliberately extends Error instead of Exception. Existing route-level
 * catch (Exception) blocks must not convert a completed HTTP response into a
 * second 500 response during the incremental handler migration.
 */
final class ResponseSignal extends Error
{
    public function __construct(private readonly Response $response)
    {
        parent::__construct('HTTP response is ready');
    }

    public function response(): Response
    {
        return $this->response;
    }
}
