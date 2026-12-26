<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\ResponseInterface;

/**
 * Fetches a calendar file from another site, from the queue only. Every
 * redirect is checked like the first address, and the connection goes to the
 * IP address that was checked, so a name can't lead elsewhere in between.
 */
class Download
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_REDIRECTS = 3;

    /** Seconds for all of it, redirects included. */
    public const SECONDS = 25;

    /** @var callable */
    private $handler;

    /**
     * cURL by name: Guzzle's own choice can be PHP's streams, which ignore the
     * IP address the connection is tied to.
     */
    public function __construct(private Address $address, ?callable $handler = null)
    {
        $this->handler = $handler ?? new CurlHandler();
    }

    /** @throws CannotFollow */
    public function get(string $url, ?string $etag = null, ?string $lastModified = null): Answer
    {
        $until = microtime(true) + self::SECONDS;
        $url = $this->address->clean($url);
        $headers = array_filter(['If-None-Match' => $etag, 'If-Modified-Since' => $lastModified]);

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = $this->request($url, $headers, $until - microtime(true));
            $status = $response->getStatusCode();

            if ($status === 200) {
                return new Answer(self::unpack((string) $response->getBody()), self::validator($response, 'ETag'), self::validator($response, 'Last-Modified'));
            }
            if ($status === 304 && $headers) {
                return new Answer(null);
            }
            if (! in_array($status, [301, 302, 303, 307, 308], true) || ! $response->hasHeader('Location')) {
                throw new CannotFollow(CannotFollow::STATUS.':'.$status);
            }

            $url = $this->address->clean($this->next($url, $response->getHeaderLine('Location')));
        }

        throw new CannotFollow(CannotFollow::REDIRECTS);
    }

    /** @param array<string, string> $headers */
    private function request(string $url, array $headers, float $seconds): ResponseInterface
    {
        $uri = new Uri($url);
        $ip = $this->address->resolve($uri->getHost());

        if ($seconds <= 0) {
            throw new CannotFollow(CannotFollow::NO_ANSWER);
        }

        $body = Utils::streamFor('');
        $size = 0;
        $tooLarge = false;

        try {
            return (new Client(['handler' => $this->handler]))->request('GET', $uri, [ // standards-ok: the client must use this handler, or the connection isn't tied to the checked address
                'allow_redirects' => false,
                'http_errors' => false,
                'connect_timeout' => 5,
                'timeout' => $seconds,
                // A proxy would look the name up again, past the check.
                'proxy' => '',
                // Unpacked below, where a small answer can't grow past the limit.
                'decode_content' => false,
                'sink' => FnStream::decorate($body, [
                    // Taking less than it was given makes cURL hang up.
                    'write' => function (string $part) use ($body, &$size, &$tooLarge): int {
                        $size += strlen($part);
                        $tooLarge = $size > self::MAX_BYTES;

                        return $tooLarge ? 0 : $body->write($part);
                    },
                ]),
                'headers' => $headers + [
                    'Accept' => 'text/calendar, */*;q=0.5',
                    'User-Agent' => 'Mozilla/5.0 (compatible; FlarumCalendar/2; +https://github.com/ernestdefoe/calendar)',
                ],
                'curl' => [
                    CURLOPT_RESOLVE => [trim($uri->getHost(), '[]').':'.($uri->getPort() ?? 443).':'.(str_contains($ip, ':') ? "[$ip]" : $ip)],
                ],
            ]);
        } catch (GuzzleException) {
            // Its message has the address in it, so it goes no further.
            throw new CannotFollow($tooLarge ? CannotFollow::TOO_LARGE : CannotFollow::NO_ANSWER);
        }
    }

    /** Apple's calendars come gzipped, asked for or not. */
    private static function unpack(string $body): string
    {
        if (! str_starts_with($body, "\x1F\x8B")) {
            return $body;
        }

        // Warns, and gives false, when it would be larger than that.
        $unpacked = @gzdecode($body, self::MAX_BYTES);

        return $unpacked === false ? throw new CannotFollow(CannotFollow::TOO_LARGE) : $unpacked;
    }

    private function next(string $url, string $location): string
    {
        try {
            return (string) UriResolver::resolve(new Uri($url), new Uri($location));
        } catch (\InvalidArgumentException) {
            throw new CannotFollow(CannotFollow::ADDRESS);
        }
    }

    /** ETag or Last-Modified, to ask with next time; one too long to keep is left out. */
    private static function validator(ResponseInterface $response, string $name): ?string
    {
        $value = $response->getHeaderLine($name);

        return $value !== '' && strlen($value) <= 255 && preg_match('/^[\x20-\x7E]+$/D', $value) ? $value : null;
    }
}
