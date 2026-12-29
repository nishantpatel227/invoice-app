<?php

namespace App\Enums;

/** Features only Pro (or a trial) includes. Everything not listed here is free. Free has a few clients and products: freeLimit(). */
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
    case Deposits = 'deposits';
    case LateFees = 'late_fees';
    case Attachments = 'attachments';
    case Statements = 'statements';
    case Reports = 'reports';
    case Expenses = 'expenses';
    case Teams = 'teams';

    /** How many the free plan can save, for features it has a taste of. */
    public function freeLimit(): int
    {
        return (int) config("plans.plans.free.limits.{$this->value}", 0);
    }

    /** For messages: "Estimates are part of Pro." */
    public function label(): string
    {
        return match ($this) {
            self::Clients => 'Unlimited clients',
            self::Products => 'Unlimited products and services',
            self::Estimates => 'Estimates',
            self::Emailing => 'Unlimited emailing',
            self::Portal => 'Client portal links',
            self::OnlinePayments => 'Online payments',
            self::Recurring => 'Recurring invoices',
            self::Reminders => 'Automatic reminders',
            self::Deposits => 'Deposits',
            self::LateFees => 'Late fees',
            self::Attachments => 'File attachments',
            self::Statements => 'Client statements',
            self::Reports => 'Reports',
            self::Expenses => 'Expense tracking',
            self::Teams => 'Teammates',
        };
    }

    /** One line on the pricing page and in the upgrade dialog. */
    public function description(): string
    {
        return match ($this) {
            self::Clients => 'Save everyone you bill and pick them on any invoice. Free saves '.$this->freeLimit().'.',
            self::Products => 'Everything you sell often, ready to add to a line. Free saves '.$this->freeLimit().'.',
            self::Estimates => 'Send quotes your clients accept online, then turn them into invoices.',
            self::Emailing => 'Email as many invoices as you need, plus estimates and statements. Free sends 10 invoices a day.',
            self::Portal => 'A private page where each client sees everything you’ve sent them.',
            self::OnlinePayments => 'A Pay now button on invoices through your Stripe account.',
            self::Recurring => 'Retainers and subscriptions made and sent on schedule.',
            self::Reminders => 'Polite emails before an invoice is due and when it’s overdue.',
            self::Deposits => 'Ask for part upfront, by percentage or amount, and the rest later.',
            self::LateFees => 'Add a fee when an invoice is paid late, by hand or automatically.',
            self::Attachments => 'Send a photo, contract or timesheet with an invoice.',
            self::Statements => 'One PDF with everything a client still owes.',
            self::Reports => 'Tax collected, who owes what, and sales by client, with CSV exports.',
            self::Expenses => 'Log what you spend with the receipt, and bill it on to a client at cost.',
            self::Teams => 'Bring in your accountant or a teammate.',
        };
    }

    public function upgradeMessage(): string
    {
        if ($limit = $this->freeLimit()) {
            return "The free plan includes {$limit} saved ".str($this === self::Clients ? 'client' : 'product')->plural($limit).'. Upgrade to Pro for more.';
        }

        return $this->label().(in_array($this, [self::Emailing, self::Expenses], true) ? ' is' : ' are').' part of Pro.';
    }
}
