<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class CrmPermissionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = auth('session')->user();
        if ($user === null) {
            return $this->forbiddenResponse($request, 'Authentication required.', 401);
        }

        $requiredPermissions = is_array($arguments) ? $arguments : [];
        foreach ($requiredPermissions as $permission) {
            if (! $user->can($permission)) {
                return $this->forbiddenResponse(
                    $request,
                    'You do not have permission to perform this action (' . $permission . ').',
                    403
                );
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function forbiddenResponse(RequestInterface $request, string $message, int $statusCode): ResponseInterface
    {
        $uriPath = '/' . ltrim($request->getUri()->getPath(), '/');
        if ($request->isAJAX() || str_starts_with($uriPath, '/api/')) {
            return service('response')
                ->setStatusCode($statusCode)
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

        return redirect()->to('/dashboard')->with('error', $message);
    }
}
