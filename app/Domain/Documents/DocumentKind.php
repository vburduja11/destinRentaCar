<?php

namespace App\Domain\Documents;

/** The PDFs we issue (spec §6, Figma "Documents & PDFs" 180:177). US Letter, 36 pt margins. */
enum DocumentKind: string
{
    case Confirmation = 'confirmation';
    case Invoice = 'invoice';
    case Agreement = 'agreement';
    case Inspection = 'inspection';
    case DepositHold = 'deposit_hold';
    case AdditionalCharges = 'additional_charges';
    case DepositRelease = 'deposit_release';
    case Refund = 'refund';

    public function title(): string
    {
        return match ($this) {
            self::Confirmation => 'Reservation Confirmation',
            self::Invoice => 'Invoice & Payment Receipt',
            self::Agreement => 'Rental Agreement',
            self::Inspection => 'Vehicle Inspection Report',
            self::DepositHold => 'Deposit Hold Receipt',
            self::AdditionalCharges => 'Additional Charges Invoice',
            self::DepositRelease => 'Deposit Release Notice',
            self::Refund => 'Refund Receipt',
        };
    }

    /** File name stem, e.g. "invoice-INV-10458-1". */
    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }
}
