<?php

namespace App\Domain\Emails;

use App\Domain\Documents\DocumentKind;

/**
 * The emails (spec §6, Figma "Documents & PDFs" emails 434:1375…, airport 503:1115…).
 * C = to the renter, S = to staff (owners and managers, "the bookings team").
 */
enum EmailKind: string
{
    case BookingConfirmed = 'c01';
    case PaymentReceipt = 'c02';
    case LicenseApproved = 'c03';
    case NewPhotoNeeded = 'c04';
    case LicenseNotApproved = 'c05';
    case AgreementReady = 'c06';
    case PickupReminder = 'c07';
    case DepositHoldPlaced = 'c08';
    case TripComplete = 'c09';
    case AdditionalCharges = 'c10';
    case RefundIssued = 'c11';
    case PayLink = 'c12';
    case GoodToGo = 'c13';
    case AirportDropOff = 'c14';
    case DepositCardLink = 'c15';
    case ReviewRequest = 'c16';   // SEO phase 2: after a good return, only once the agency sets the review link
    case DocumentExpired = 'c17'; // input checks: the license or insurance ends before the trip (nightly check)
    case StaffNewBooking = 's01';
    case StaffLicenseToReview = 's02';
    case StaffPaymentFailed = 's03';
    case StaffDepositExpiring = 's04';
    case StaffDisputeOpened = 's05';
    case StaffReadyToDeliver = 's06';
    case StaffDocumentExpired = 's07';

    /** The email that carries a document, for "Email to renter" (inspection reports go with nothing). */
    public static function forDocument(DocumentKind $kind): ?self
    {
        return match ($kind) {
            DocumentKind::Confirmation => self::BookingConfirmed,
            DocumentKind::Invoice => self::PaymentReceipt,
            DocumentKind::Agreement => self::AgreementReady,
            DocumentKind::DepositHold => self::DepositHoldPlaced,
            DocumentKind::DepositRelease => self::TripComplete,
            DocumentKind::AdditionalCharges => self::AdditionalCharges,
            DocumentKind::Refund => self::RefundIssued,
            DocumentKind::Inspection => null,
        };
    }

    public function code(): string
    {
        return strtoupper($this->value);
    }

    public function toStaff(): bool
    {
        return str_starts_with($this->value, 's');
    }

    /** Short name for the admin's "Emails" tab. */
    public function label(): string
    {
        return match ($this) {
            self::BookingConfirmed => 'Booking confirmed',
            self::PaymentReceipt => 'Payment receipt',
            self::LicenseApproved => 'License approved',
            self::NewPhotoNeeded => 'New photo needed',
            self::LicenseNotApproved => 'License not approved',
            self::AgreementReady => 'Agreement ready',
            self::PickupReminder => 'Pickup reminder',
            self::DepositHoldPlaced => 'Deposit hold placed',
            self::TripComplete => 'Trip complete',
            self::AdditionalCharges => 'Additional charges',
            self::RefundIssued => 'Refund issued',
            self::PayLink => 'Pay link',
            self::GoodToGo => 'Welcome · car at the airport',
            self::AirportDropOff => 'Drop-off instructions',
            self::DepositCardLink => 'Deposit card link',
            self::ReviewRequest => 'Review request',
            self::StaffNewBooking => 'Staff · new booking',
            self::StaffLicenseToReview => 'Staff · license to review',
            self::StaffPaymentFailed => 'Staff · payment failed',
            self::StaffDepositExpiring => 'Staff · deposit expiring',
            self::StaffDisputeOpened => 'Staff · dispute opened',
            self::StaffReadyToDeliver => 'Staff · ready to deliver',
            self::DocumentExpired => 'Document expires before the trip',
            self::StaffDocumentExpired => 'Staff · document expired',
        };
    }
}
