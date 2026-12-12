<?php

namespace App\Enums;

/** Features only the paid plan (or a trial) includes. Everything not listed here is free. */
enum Feature: string
{
    case Clients = 'clients';
    case Products = 'products';
    case Estimates = 'estimates';
    case Emailing = 'emailing';
    case Portal = 'portal';
    case OnlinePayments = 'online_payments';
    case Recurring = 'recurring';
    case Reminders = 'reminders';
    case Reports = 'reports';
    case Teams = 'teams';

    /** For messages: "Saved clients are part of the paid plan." */
    public function label(): string
    {
        return match ($this) {
            self::Clients => 'Saved clients',
            self::Products => 'Saved products and services',
            self::Estimates => 'Estimates',
            self::Emailing => 'Emailing invoices and estimates',
            self::Portal => 'Client portal links',
            self::OnlinePayments => 'Online payments',
            self::Recurring => 'Recurring invoices',
            self::Reminders => 'Automatic reminders',
            self::Reports => 'Reports',
            self::Teams => 'Teammates',
        };
    }

    public function upgradeMessage(): string
    {
        return $this->label().($this === self::Emailing ? ' is' : ' are').' part of the paid plan.';
    }
}
