<?php

namespace App\Policies;

/** Estimates follow the same rules as invoices: the open team sees them, owners and accountants change them. */
class EstimatePolicy extends InvoicePolicy {}
