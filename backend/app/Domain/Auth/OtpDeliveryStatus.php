<?php

namespace App\Domain\Auth;

enum OtpDeliveryStatus: string
{
    case Queued = 'queued';
    case Accepted = 'accepted';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Expired = 'expired';
}
