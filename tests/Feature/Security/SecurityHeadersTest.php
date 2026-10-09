<?php

it('sends the security headers', function () {
    $response = $this->get('/');
    $csp = $response->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("base-uri 'self'")
        ->toContain("form-action 'self'")
        ->toContain("object-src 'none'")
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+'/")
        ->not->toContain("'unsafe-eval'");

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
});

it('puts the CSP nonce on the rendered scripts', function () {
    $response = $this->get('/');
    preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $m);

    expect($response->getContent())->toContain('nonce="'.$m[1].'"');
});

it('sends HSTS only in production', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');

    app()->detectEnvironment(fn () => 'production');

    $this->get('/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});
