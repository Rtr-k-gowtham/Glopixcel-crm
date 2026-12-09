<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class CrmAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = auth('session');

        if (! $auth->loggedIn()) {
            return $this->unauthorizedResponse($request, 'Authentication required. Please sign in.');
        }

        $user = $auth->user();
        if ($user === null || ! $user->isActivated() || $user->isBanned()) {
            $auth->logout();

            return $this->unauthorizedResponse($request, 'Your account is inactive or suspended. Contact an administrator.');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function unauthorizedResponse(RequestInterface $request, string $message): ResponseInterface
    {
        $uriPath = '/' . ltrim($request->getUri()->getPath(), '/');
        if ($request->isAJAX() || str_starts_with($uriPath, '/api/')) {
            return service('response')
                ->setStatusCode(401)
                ->setJSON([
                    'success' => false,
                    'message' => $message,
                    'errors'  => [],
                    'csrf'    => [
                        'name' => csrf_token(),
                        'hash' => csrf_hash(),
                    ],
                ]);
        }

        session()->setTempdata('beforeLoginUrl', current_url(), 300);

        return redirect()->to('/login')->with('error', $message);
    }
}
