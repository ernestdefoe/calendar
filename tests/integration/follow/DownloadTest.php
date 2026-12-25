<?php

namespace ErnestDefoe\Calendar\Tests\integration\follow;

use ErnestDefoe\Calendar\Follow\Address;
use ErnestDefoe\Calendar\Follow\CannotFollow;
use ErnestDefoe\Calendar\Follow\Download;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/** Which addresses the server fetches, and how much of what it is sent. */
class DownloadTest extends TestCase
{
    /** @var list<array{RequestInterface, array<string, mixed>}> */
    private array $asked = [];

    /** @param array<string, list<string>> $names host => IP addresses */
    private function address(array $names): Address
    {
        return new class($names) extends Address {
            public function __construct(private array $names)
            {
            }

            protected function lookUp(string $host): array
            {
                return $this->names[$host] ?? [];
            }
        };
    }

    private function download(array $names, Response ...$answers): Download
    {
        return new Download($this->address($names), function (RequestInterface $request, array $options) use (&$answers) {
            $this->asked[] = [$request, $options];
            $answer = array_shift($answers);

            // As cURL does it: the body in pieces, and it stops when one isn't taken.
            foreach (str_split((string) $answer->getBody(), 16384) as $part) {
                if ($options['sink']->write($part) !== strlen($part)) {
                    return Create::rejectionFor(new \GuzzleHttp\Exception\RequestException('Failed writing to '.$request->getUri(), $request));
                }
            }
            $options['sink']->rewind();

            return Create::promiseFor($answer->withBody($options['sink']));
        });
    }

    private function refusal(callable $do): string
    {
        try {
            $do();
        } catch (CannotFollow $e) {
            return $e->getMessage();
        }

        return 'none';
    }

    public static function badAddresses(): array
    {
        return array_map(fn (string $url) => [$url], [
            '', 'calendar', 'http://example.com/a.ics', 'ftp://example.com/a.ics', 'file:///etc/passwd', 'gopher://example.com/', 'javascript:alert(1)',
            'https://', 'https:///a.ics', 'https://localhost/', 'https://intranet/a.ics', 'https://user:secret@example.com/', 'https://example.com@localhost/',
            'https://0177.0.0.1/', 'https://2130706433/', 'https://0x7f000001/', 'https://0x7f.0.0.1/', 'https://127.1/', 'https://127.0.0.1./', 'https://1.1.1.1]/', 'https://[1.1.1.1]/', 'https://example.com./',
            "https://example.com/\r\nX: y", "https://example.com/a b", 'https://example.com\\@localhost/', 'https://exämple.com/',
            'https://example.com/'.str_repeat('a', 2000),
        ]);
    }

    #[Test]
    #[DataProvider('badAddresses')]
    public function an_address_must_be_https_on_a_site_with_a_name(string $url)
    {
        $this->assertSame(CannotFollow::ADDRESS, $this->refusal(fn () => (new Address())->clean($url)));
    }

    #[Test]
    public function an_address_is_cleaned()
    {
        $address = new Address();

        $this->assertSame('https://example.com/a.ics?b=1', $address->clean(' webcal://Example.com/a.ics?b=1#part '));
        $this->assertSame('https://example.com:8443/', $address->clean('WEBCALS://example.com:8443'));
        $this->assertSame('https://calendar.google.com/calendar/ical/en.usa%23holiday%40group.v.calendar.google.com/public/basic.ics', $address->clean('https://calendar.google.com/calendar/ical/en.usa%23holiday%40group.v.calendar.google.com/public/basic.ics'));
        $this->assertSame('https://[2606:4700::1111]/', $address->clean('https://[2606:4700::1111]/'));
    }

    #[Test]
    public function only_public_ip_addresses_are_public()
    {
        foreach (['93.184.215.14', '1.1.1.1', '103.195.100.103', '2606:4700::1111', '2a01:4f8::1'] as $ip) {
            $this->assertTrue(Address::isPublic($ip), $ip);
        }

        foreach ([
            '0.0.0.0', '10.0.0.1', '100.64.0.1', '100.100.100.200', '127.0.0.1', '127.8.8.8', '168.63.129.16', '169.254.169.254', '172.16.0.1', '172.31.255.255',
            '192.0.0.192', '192.0.2.1', '192.168.1.1', '198.18.0.1', '198.51.100.1', '203.0.113.1', '224.0.0.1', '239.1.1.1', '240.0.0.1', '255.255.255.255',
            '::', '::1', '::ffff:127.0.0.1', '::ffff:1.1.1.1', '::127.0.0.1', '64:ff9b::7f00:1', '64:ff9b:1::1', '100::1', '2001::1', '2001:0:7f00:1::', '2001:db8::1',
            '2002:7f00:1::', '3fff::1', '5f00::1', 'fc00::1', 'fd00:ec2::254', 'fe80::1', 'fec0::1', 'ff02::1', 'not an address',
        ] as $ip) {
            $this->assertFalse(Address::isPublic($ip), $ip);
        }
    }

    #[Test]
    public function every_ip_address_of_a_name_must_be_public()
    {
        $address = $this->address(['fine.test' => ['1.1.1.1', '2606:4700::1111'], 'mixed.test' => ['1.1.1.1', '10.0.0.1'], 'inside.test' => ['::1']]);

        $this->assertSame('1.1.1.1', $address->resolve('fine.test'));
        $this->assertSame(CannotFollow::NOT_PUBLIC, $this->refusal(fn () => $address->resolve('mixed.test')));
        $this->assertSame(CannotFollow::NOT_PUBLIC, $this->refusal(fn () => $address->resolve('inside.test')));
        $this->assertSame(CannotFollow::NOT_PUBLIC, $this->refusal(fn () => $address->resolve('[::1]')));
        $this->assertSame(CannotFollow::NOT_FOUND, $this->refusal(fn () => $address->resolve('nowhere.test')));
    }

    #[Test]
    public function the_connection_goes_to_the_ip_address_that_was_checked()
    {
        $this->download(['a.test' => ['1.1.1.1']], new Response(200, [], 'x'))->get('https://a.test:8443/a.ics');

        $options = $this->asked[0][1];
        $this->assertSame(['a.test:8443:1.1.1.1'], $options['curl'][CURLOPT_RESOLVE]);
        $this->assertFalse($options['allow_redirects']);
        $this->assertSame('', $options['proxy']);
        $this->assertGreaterThan(0, $options['timeout']);
        $this->assertNotFalse($options['verify'] ?? true);
    }

    #[Test]
    public function each_redirect_is_checked_again()
    {
        $names = ['a.test' => ['1.1.1.1'], 'b.test' => ['8.8.8.8'], 'inside.test' => ['127.0.0.1']];
        $to = fn (string $url) => new Response(302, ['Location' => $url]);

        $answer = $this->download($names, $to('https://b.test/x/'), $to('../y.ics'), new Response(200, [], 'body'))->get('https://a.test/');
        $this->assertSame('body', $answer->body);
        $this->assertSame(['https://a.test/', 'https://b.test/x/', 'https://b.test/y.ics'], array_map(fn (array $a) => (string) $a[0]->getUri(), $this->asked));
        $this->assertSame(['b.test:443:8.8.8.8'], $this->asked[1][1]['curl'][CURLOPT_RESOLVE]);

        foreach (['https://inside.test/' => CannotFollow::NOT_PUBLIC, 'https://169.254.169.254/latest/meta-data' => CannotFollow::NOT_PUBLIC, 'http://b.test/' => CannotFollow::ADDRESS, 'file:///etc/passwd' => CannotFollow::ADDRESS, '//localhost/' => CannotFollow::ADDRESS] as $url => $reason) {
            $this->asked = [];
            $this->assertSame($reason, $this->refusal(fn () => $this->download($names, $to($url))->get('https://a.test/')), $url);
            $this->assertCount(1, $this->asked, $url);
        }

        $around = array_fill(0, 9, $to('https://a.test/'));
        $this->assertSame(CannotFollow::REDIRECTS, $this->refusal(fn () => $this->download($names, ...$around)->get('https://a.test/')));
    }

    #[Test]
    public function what_is_too_large_is_cut_off()
    {
        $names = ['a.test' => ['1.1.1.1']];
        $get = fn (string $body) => $this->download($names, new Response(200, [], $body))->get('https://a.test/');

        $this->assertSame(Download::MAX_BYTES, strlen($get(str_repeat('a', Download::MAX_BYTES))->body));
        $this->assertSame(CannotFollow::TOO_LARGE, $this->refusal(fn () => $get(str_repeat('a', Download::MAX_BYTES + 1))));

        // Packed: read like any other, but not when it unpacks to more than that.
        $this->assertSame('BEGIN:VCALENDAR', $get((string) gzencode('BEGIN:VCALENDAR'))->body);
        $this->assertSame(CannotFollow::TOO_LARGE, $this->refusal(fn () => $get((string) gzencode(str_repeat('a', 50 * 1024 * 1024)))));
    }

    #[Test]
    public function an_unchanged_calendar_is_not_sent_again()
    {
        $names = ['a.test' => ['1.1.1.1']];

        $first = $this->download($names, new Response(200, ['ETag' => '"v1"', 'Last-Modified' => 'Fri, 25 Dec 2026 10:00:00 GMT'], 'x'))->get('https://a.test/');
        $this->assertFalse($this->asked[0][0]->hasHeader('If-None-Match'));

        $again = $this->download($names, new Response(304))->get('https://a.test/', $first->etag, $first->lastModified);
        $this->assertNull($again->body);
        $this->assertSame('"v1"', $this->asked[1][0]->getHeaderLine('If-None-Match'));
        $this->assertSame('Fri, 25 Dec 2026 10:00:00 GMT', $this->asked[1][0]->getHeaderLine('If-Modified-Since'));

        $this->assertSame('status:304', $this->refusal(fn () => $this->download($names, new Response(304))->get('https://a.test/')));
        $this->assertSame('status:404', $this->refusal(fn () => $this->download($names, new Response(404))->get('https://a.test/')));
    }
}
