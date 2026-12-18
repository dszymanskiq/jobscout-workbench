<?php

namespace App\Enums;

enum JobOfferReviewStatus: string
{
    case Incoming = 'incoming';
    case ToApply = 'to_apply';
    case Skipped = 'skipped';
    case Archived = 'archived';
}
