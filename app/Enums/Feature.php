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
    case Expenses = 'expenses';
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
            self::Expenses => 'Expense tracking',
            self::Teams => 'Teammates',
        };
    }

    /** One line on the pricing page and in the upgrade dialog. */
    public function description(): string
    {
        return match ($this) {
            self::Clients => 'Save clients once and pick them on every invoice.',
            self::Products => 'A catalogue of what you sell, ready to add to a line.',
            self::Estimates => 'Send quotes your clients accept online, then turn them into invoices.',
            self::Emailing => 'Email invoices and estimates with the PDF attached.',
            self::Portal => 'A private page where each client sees everything you’ve sent them.',
            self::OnlinePayments => 'A Pay now button on invoices through your Stripe account.',
            self::Recurring => 'Retainers and subscriptions made and sent on schedule.',
            self::Reminders => 'Polite emails when an invoice is overdue.',
            self::Reports => 'Tax collected, who owes what, and sales by client, with CSV exports.',
            self::Expenses => 'Log what you spend with the receipt, and bill it on to a client at cost.',
            self::Teams => 'Bring in your accountant or a teammate.',
        };
    }

    public function upgradeMessage(): string
    {
        return $this->label().(in_array($this, [self::Emailing, self::Expenses], true) ? ' is' : ' are').' part of the paid plan.';
    }
}
