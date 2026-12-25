<?php

namespace App\Enums;

/**
 * The part of Anysio a What's New change belongs to. Changes in an update are grouped by
 * category, in the order of the cases below.
 */
enum ReleaseCategory: string
{
    case DASHBOARD = 'dashboard';
    case PROPERTY = 'property';
    case TENANT = 'tenant';
    case OWNER = 'owner';
    case LEASE = 'lease';
    case CHECK_OUT = 'check_out';
    case REFUND = 'refund';
    case INVOICE = 'invoice';
    case PAYMENT = 'payment';
    case REPORT = 'report';
    case UTILITIES = 'utilities';
    case MAINTENANCE = 'maintenance';
    case SERVICE_REQUEST = 'service_request';
    case OWNER_PORTAL = 'owner_portal';
    case TENANT_PORTAL = 'tenant_portal';
    case STAFF = 'staff';
    case SETTINGS = 'settings';
    case SUBSCRIPTION = 'subscription';
    case AUDIT_LOG = 'audit_log';
    case HANDBOOK = 'handbook';
    case WHATS_NEW = 'whats_new';
    case ACCOUNT = 'account';
    case GENERAL = 'general';

    public function label(): string
    {
        return match ($this) {
            self::DASHBOARD => 'Dashboard',
            self::PROPERTY => 'Property',
            self::TENANT => 'Tenant',
            self::OWNER => 'Owner',
            self::LEASE => 'Lease',
            self::CHECK_OUT => 'Lease Check Out',
            self::REFUND => 'Refund',
            self::INVOICE => 'Invoice',
            self::PAYMENT => 'Payment & Wallet',
            self::REPORT => 'Reports',
            self::UTILITIES => 'Water & Utilities',
            self::MAINTENANCE => 'Maintenance',
            self::SERVICE_REQUEST => 'Service Request',
            self::OWNER_PORTAL => 'Owner Portal',
            self::TENANT_PORTAL => 'Tenant Portal',
            self::STAFF => 'Staff & Roles',
            self::SETTINGS => 'Settings',
            self::SUBSCRIPTION => 'Subscription',
            self::AUDIT_LOG => 'Audit Log',
            self::HANDBOOK => 'Handbook',
            self::WHATS_NEW => "What's New",
            self::ACCOUNT => 'Login & Account',
            self::GENERAL => 'General',
        };
    }

    public function position(): int
    {
        return array_search($this, self::cases(), true);
    }

    /** Matches a label or value, ignoring case: "Lease Check Out" or "check_out". */
    public static function fromName(string $name): ?self
    {
        $name = trim($name);

        return self::tryFrom(strtolower($name)) ?? collect(self::cases())->first(fn (self $c) => strcasecmp($c->label(), $name) === 0);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
