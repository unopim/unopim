<?php

namespace Webkul\Admin\Sso;

final readonly class SsoIdentity
{
    /**
     * @param  string  $identifier  Provider-side immutable subject id. Email is mutable and
     *                              can be reassigned to a different person, so it is only
     *                              used to link an account the first time.
     * @param  array<string, mixed>  $raw
     * @param  bool  $emailVerified  Whether the provider vouches that the address belongs to
     *                               the signer. Only a verified address may link an existing
     *                               account by email; unverified is the safe default.
     */
    public function __construct(
        public string $identifier,
        public string $email,
        public ?string $name = null,
        public array $raw = [],
        public bool $emailVerified = false,
    ) {}
}
