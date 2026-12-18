<?php

namespace App\Enums;

enum JobOfferStatus: string
{
    case ToReview = 'to_review';
    case ToApply = 'to_apply';
    case Applied = 'applied';
    case Skipped = 'skipped';
    case Closed = 'closed';

    public function reviewStatus(): ?JobOfferReviewStatus
    {
        return match ($this) {
            self::ToReview => JobOfferReviewStatus::Incoming,
            self::ToApply => JobOfferReviewStatus::ToApply,
            self::Applied => null,
            self::Skipped => JobOfferReviewStatus::Skipped,
            self::Closed => JobOfferReviewStatus::Archived,
        };
    }

    public static function fromReviewStatus(JobOfferReviewStatus $status): self
    {
        return match ($status) {
            JobOfferReviewStatus::Incoming => self::ToReview,
            JobOfferReviewStatus::ToApply => self::ToApply,
            JobOfferReviewStatus::Skipped => self::Skipped,
            JobOfferReviewStatus::Archived => self::Closed,
        };
    }
}
