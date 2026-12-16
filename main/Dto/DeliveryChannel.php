<?php

namespace Main\Dto;

enum DeliveryChannel: string
{
    case PUBLIC = 'public';
    case PRIVATE = 'private';
    case TEMPORARY = 'temporary';
}
