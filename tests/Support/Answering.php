<?php

declare(strict_types=1);

namespace Coho\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Answers every request with one response, recording what it was asked. */
final class Answering implements ClientInterface
{
    /** @var list<array{url: string, headers: array<string, string>}> */
    public array $calls = [];

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status = 200,
        public mixed $body = ['roots' => [], 'entries' => [], 'unresolved' => [], 'hasMore' => false],
        public array $headers = ['content-type' => 'application/json'],
    )
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values)
        {
            $headers[strtolower($name)] = implode(', ', $values);
        }
        $this->calls[] = ['url' => (string) $request->getUri(), 'headers' => $headers];
        $content = is_string($this->body) ? $this->body : json_encode($this->body, JSON_THROW_ON_ERROR);
        return new Response($this->status, $this->headers, $content);
    }
}
