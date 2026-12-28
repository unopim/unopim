<?php

use Webkul\SmartImport\Media\Downloader;
use Webkul\SmartImport\Media\References;
use Webkul\SmartImport\Sources\NameSource;

it('finds every image a cell refers to', function (string $cell, array $expected): void {
    expect(References::in($cell))->toBe($expected);
})->with([
    'links with commas'   => ['https://a.test/w_1,h_2/x.jpg, https://a.test/y.jpg', ['https://a.test/w_1,h_2/x.jpg', 'https://a.test/y.jpg']],
    'names'               => ['a.jpg; b.jpg|c.jpg', ['a.jpg', 'b.jpg', 'c.jpg']],
    'lines'               => ["a.jpg\nhttps://a.test/b.jpg", ['a.jpg', 'https://a.test/b.jpg']],
    'html'                => ['<img src="https://a.test/x.png">', ['https://a.test/x.png']],
    'spreadsheet formula' => ['=IMAGE("https://a.test/x.png")', ['https://a.test/x.png']],
    'nothing'             => ['  ', []],
]);

it('downloads the file behind a sharing link', function (string $link, string $address): void {
    expect(References::address($link))->toBe($address);
})->with([
    ['https://drive.google.com/file/d/AbC_1-2/view?usp=sharing', 'https://drive.usercontent.google.com/download?id=AbC_1-2&export=download'],
    ['https://www.dropbox.com/s/x/a.png?rlkey=1&dl=0', 'https://www.dropbox.com/s/x/a.png?rlkey=1&raw=1'],
    ['//cdn.test/a b.png', 'https://cdn.test/a%20b.png'],
]);

it('never calls an address that is not public or not plain', function (string $url): void {
    $downloader = new class extends Downloader
    {
        protected function request(string $url, array $pin): array
        {
            throw new RuntimeException("Called {$url}");
        }
    };

    expect($downloader->get($url))->toBeNull();
})->with([
    'http://127.0.0.1/a.png',
    'http://169.254.169.254/latest/meta-data',
    'http://[::1]/a.png',
    'http://10.0.0.1/a.png',
    'http://user@93.184.216.34/a.png',
    'http://93.184.216.34\\@127.0.0.1/a.png',
    'file:///etc/passwd',
]);

it('checks the address a redirect leads to', function (): void {
    $downloader = new class extends Downloader
    {
        public int $calls = 0;

        protected function request(string $url, array $pin): array
        {
            $this->calls++;

            return [302, 'http://169.254.169.254/x.png', ''];
        }
    };

    expect($downloader->get('http://93.184.216.34/a.png'))->toBeNull()
        ->and($downloader->calls)->toBe(1);
});

it('connects straight to the address it checked, never through a proxy of the environment', function (): void {
    $downloader = new class extends Downloader
    {
        public function sent(string $url): array
        {
            $contents = '';

            return $this->options($url, [CURLOPT_RESOLVE => ['cdn.test:443:93.184.216.34']], $contents);
        }
    };

    expect($downloader->sent('https://cdn.test/a.png'))
        ->toHaveKey(CURLOPT_PROXY, '')
        ->toHaveKey(CURLOPT_NOPROXY, '*')
        ->toHaveKey(CURLOPT_RESOLVE, ['cdn.test:443:93.184.216.34']);
});

it('tells image columns from columns about images', function (string $column, array $samples, bool $isMedia): void {
    expect(resolve(NameSource::class)->isMedia($column, $samples))->toBe($isMedia);
})->with([
    ['Picture', ['https://a.test/1'], true],
    ['Link 1', ['https://a.test/1.jpg'], true],
    ['Image Position', ['1', '2'], false],
    ['Image Alt Text', ['Red shoe'], false],
    ['Product URL', ['https://a.test/shoe'], false],
]);
