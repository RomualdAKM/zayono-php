<?php

declare(strict_types=1);

namespace Zayono\Exceptions;

/**
 * Connection failure, timeout, or DNS error — never reached the server.
 *
 * The SDK already retries these transparently per `maxRetries`; this
 * is raised once retries are exhausted.
 */
class NetworkException extends ZayonoException
{
}
