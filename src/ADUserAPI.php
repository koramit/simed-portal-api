<?php

namespace Koramit\SiMEDPortalAPI;

use Koramit\SiMEDPortalAPI\DTOs\ResponseDto;
use Koramit\SiMEDPortalAPI\Traits\PortalCallable;

class ADUserAPI
{
    use PortalCallable;

    public function getUser(string|int $id): ResponseDto
    {
        // org_id is 8 digits on the Portal (digits:8); anything else is a login.
        $data = ctype_digit((string) $id)
            ? ['org_id' => $id]
            : ['login' => $id];

        return $this->makePost('user', $data);
    }

    /**
     * Not repeatable: if the connection breaks after the Portal may have received the request,
     * a retry could count a wrong password again towards the AD lockout.
     */
    public function authenticate(string $login, string $password): ResponseDto
    {
        return $this->makePost('authenticate', [
            'login' => $login,
            'password' => $password,
        ], repeatable: false);
    }
}
