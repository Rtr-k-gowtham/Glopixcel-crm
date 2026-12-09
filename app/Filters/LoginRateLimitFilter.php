<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class LoginRateLimitFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtolower($request->getMethod()) !== 'post') {
            return null;
        }

        $throttler = Services::throttler();
        $key       = 'login_rate_' . md5((string) $request->getIPAddress());

        // Allow up to 10 attempts per 60 seconds per IP at transport level
        if ($throttler->check($key, 10, MINUTE) === false) {
            $retryAfter = $throttler->getTokentime();
            if ($request->isAJAX()) {
                return service('response')
                    ->setStatusCode(429)
                    ->setJSON([
                        'success' => false,
                        'message' => 'Too many login attempts. Please wait ' . $retryAfter . ' seconds and try again.',
                        'errors'  => [],
                    ]);
            }

            return redirect()->back()->withInput()->with(
                'error',
                'Too many attempts from your IP. Please wait ' . $retryAfter . ' seconds before trying again.'
            );
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
