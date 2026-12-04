<?php

namespace App\Shared\Data;

/** Une réponse qui ne porte qu'un message : `{"message": "…"}`. */
final class MessageData extends BaseData
{
    public function __construct(
        public string $message,
    ) {}
}
