<?php

namespace HataShop\Support;

use Symfony\Component\HttpFoundation\Response;

/**
 * Pages that are one visitor's own: out of search and of every cache.
 */
abstract class PrivatePages extends BasePages
{
    /**
     * @template TResponse of Response
     *
     * @param  TResponse  $response
     * @return TResponse
     */
    protected static function unshared(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
