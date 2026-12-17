<?php

namespace App\Enums;

enum JobOfferReviewStatus: string
{
    case Incoming = 'incoming';
    case Skipped = 'skipped';
    case Archived = 'archived';
}
