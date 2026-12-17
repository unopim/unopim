<?php

use Webkul\Webhook\Validators\SafeWebhookUrl;

beforeEach(function (): void {
    [$this->seed, $this->random] = fuzzGenerator();
});

dataset('restricted ipv4 ranges', [
    'shared space'         => [[100, 100], [64, 127]],
    'benchmarking'         => [[198, 198], [18, 19]],
    'loopback 127/8'       => [[127, 127], [0, 255]],
    'unspecified 0/8'      => [[0, 0], [0, 255]],
    'private 10/8'         => [[10, 10], [0, 255]],
    'private 172.16/12'    => [[172, 172], [16, 31]],
    'private 192.168/16'   => [[192, 192], [168, 168]],
    'link-local 169.254'   => [[169, 169], [254, 254]],
    'multicast 224/4'      => [[224, 239], [0, 255]],
    'reserved 240/4'       => [[240, 255], [0, 255]],
]);

it('rejects every address in a restricted IPv4 range, in any notation', function (array $first, array $second): void {
    for ($i = 0; $i < 60; $i++) {
        $octets = [$this->random->getInt(...$first), $this->random->getInt(...$second), $this->random->getInt(0, 255), $this->random->getInt(0, 255)];

        $host = match ($this->random->getInt(0, 4)) {
            0 => implode('.', $octets),
            1 => (string) (($octets[0] << 24) | ($octets[1] << 16) | ($octets[2] << 8) | $octets[3]),
            2 => implode('.', array_map(fn (int $octet): string => '0x'.dechex($octet), $octets)),
            3 => implode('.', array_map(fn (int $octet): string => '0'.decoct($octet), $octets)),
            4 => '[::ffff:'.implode('.', $octets).']',
        };

        $url = ($this->random->getInt(0, 1) ? 'http' : 'https').'://'.($this->random->getInt(0, 3) === 0 ? 'user:pass@' : '').$host.($this->random->getInt(0, 1) ? ':'.$this->random->getInt(1, 65535) : '').'/hook';

        expect(SafeWebhookUrl::validate($url))->toMatchArray(['valid' => false, 'reason' => 'restricted_ip'], "Accepted {$url} (FUZZ_SEED={$this->seed})");
        expect(SafeWebhookUrl::pinnedHttpOptions($url))->toBeNull();
    }
})->with('restricted ipv4 ranges');

it('rejects every address in a restricted IPv6 range', function (): void {
    foreach (['64:ff9b::', '64:ff9b:1::', '2002::', '2001:0::', '::'] as $prefix) {
        $address = $prefix.dechex($this->random->getInt(1, 65535)).':'.dechex($this->random->getInt(1, 65535));

        expect(SafeWebhookUrl::validate("https://[{$address}]/hook"))->toMatchArray(['valid' => false, 'reason' => 'restricted_ip']);
    }

    $prefixes = [
        'loopback'     => fn (): string => '::1',
        'link-local'   => fn (): string => sprintf('fe%x%x', $this->random->getInt(8, 11), $this->random->getInt(0, 15)),
        'unique-local' => fn (): string => sprintf('f%x%02x', $this->random->getInt(12, 13), $this->random->getInt(0, 255)),
        'multicast'    => fn (): string => sprintf('ff%02x', $this->random->getInt(0, 255)),
    ];

    for ($i = 0; $i < 400; $i++) {
        $name = $this->random->pickArrayKeys($prefixes, 1)[0];
        $prefix = $prefixes[$name]();

        $ip = $name === 'loopback'
            ? $prefix
            : $prefix.':'.implode(':', array_map(fn (): string => dechex($this->random->getInt(0, 0xFFFF)), range(1, 7)));

        $url = 'http://['.$ip.']/hook';

        expect(SafeWebhookUrl::validate($url))->toMatchArray(['valid' => false, 'reason' => 'restricted_ip'], "Accepted {$url} (FUZZ_SEED={$this->seed})");
    }
});

it('rejects anything that is not an http or https URL', function (): void {
    $alphabet = array_merge(range('a', 'z'), range('0', '9'), str_split(":/@[]?#%.-_+~\\ \t\n\0"));

    for ($i = 0; $i < 500; $i++) {
        $scheme = implode('', array_map(fn (): string => chr($this->random->getInt(97, 122)), range(1, $this->random->getInt(1, 8))));
        $tail = implode('', array_map(fn (): string => $alphabet[$this->random->pickArrayKeys($alphabet, 1)[0]], range(1, $this->random->getInt(0, 40))));

        $url = $this->random->getInt(0, 1) ? $scheme.'://'.$tail : $tail;

        if (preg_match('/^\s*https?:/i', $url)) {
            continue;
        }

        $result = SafeWebhookUrl::validate($url);

        expect($result['valid'])->toBeFalse("Accepted {$url} (FUZZ_SEED={$this->seed})")
            ->and($result['reason'])->toBeIn(['empty_url', 'invalid_url', 'invalid_scheme']);
    }
});

it('accepts public IPv4 literals and pins the connection to them', function (): void {
    $publicFirstOctets = [1, 8, 9, 13, 20, 34, 52, 64, 81, 104, 151, 185, 208];

    for ($i = 0; $i < 200; $i++) {
        $ip = implode('.', [$publicFirstOctets[$this->random->pickArrayKeys($publicFirstOctets, 1)[0]], $this->random->getInt(0, 255), $this->random->getInt(0, 255), $this->random->getInt(1, 254)]);

        $result = SafeWebhookUrl::validate("https://{$ip}/hook");

        expect($result['valid'])->toBeTrue("Rejected public {$ip} (FUZZ_SEED={$this->seed})")
            ->and(SafeWebhookUrl::httpOptions("https://{$ip}/hook")['curl'][CURLOPT_RESOLVE])->toBe(["{$ip}:443:{$ip}"]);
    }
});
