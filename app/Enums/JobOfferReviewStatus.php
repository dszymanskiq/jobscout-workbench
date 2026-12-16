<?php

namespace App\Enums;

enum JobOfferReviewStatus: string
{
    case Incoming = 'incoming';
    case Interested = 'interested';
    case Skipped = 'skipped';
    case Archived = 'archived';
}
