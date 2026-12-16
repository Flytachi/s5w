<?php

namespace Main\Dto;

enum LinkPurge: string
{
    case REVOKED = 'revoked';
    case EXPIRED = 'expired';
}
