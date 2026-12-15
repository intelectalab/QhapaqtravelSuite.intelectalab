<?php

declare(strict_types=1);

namespace App\Domain\Shared\Data;

use App\Domain\Booking\Models\Passenger;
use App\Domain\Booking\Models\Reservation;
use App\Domain\Booking\Policies\PassengerPolicy;
use App\Domain\Booking\Policies\ReservationPolicy;
use App\Domain\Catalog\Models\Provider;
use App\Domain\Catalog\Models\ProviderContact;
use App\Domain\Catalog\Policies\ProviderContactPolicy;
use App\Domain\Catalog\Policies\ProviderPolicy;
use App\Domain\Channels\Models\EcommerceOrder;
use App\Domain\Channels\Models\EcommercePassenger;
use App\Domain\Channels\Policies\EcommerceOrderPolicy;
use App\Domain\Channels\Policies\EcommercePassengerPolicy;
use App\Domain\Crm\Models\Client;
use App\Domain\Crm\Models\ClientContact;
use App\Domain\Crm\Models\CorporateTraveler;
use App\Domain\Crm\Models\Lead;
use App\Domain\Crm\Policies\ClientContactPolicy;
use App\Domain\Crm\Policies\ClientPolicy;
use App\Domain\Crm\Policies\CorporateTravelerPolicy;
use App\Domain\Crm\Policies\LeadPolicy;
use App\Domain\Finance\Models\Invoice;
use App\Domain\Finance\Models\InvoiceLine;
use App\Domain\Finance\Models\Payable;
use App\Domain\Finance\Models\Payment;
use App\Domain\Finance\Models\Receivable;
use App\Domain\Finance\Policies\InvoiceLinePolicy;
use App\Domain\Finance\Policies\InvoicePolicy;
use App\Domain\Finance\Policies\PayablePolicy;
use App\Domain\Finance\Policies\PaymentPolicy;
use App\Domain\Finance\Policies\ReceivablePolicy;
use App\Domain\Operations\Models\CashAdvance;
use App\Domain\Operations\Models\CashAdvanceExpense;
use App\Domain\Operations\Models\Driver;
use App\Domain\Operations\Models\Guide;
use App\Domain\Operations\Models\RoomingSend;
use App\Domain\Operations\Policies\CashAdvanceExpensePolicy;
use App\Domain\Operations\Policies\CashAdvancePolicy;
use App\Domain\Operations\Policies\DriverPolicy;
use App\Domain\Operations\Policies\GuidePolicy;
use App\Domain\Operations\Policies\RoomingSendPolicy;
use App\Domain\Quotes\Models\Quote;
use App\Domain\Quotes\Policies\QuotePolicy;
use Illuminate\Support\Facades\Gate;

final class SensitiveModels
{
    public const PERSONAL_COLUMNS = '(^|_)(email|phone|doc_number|birth_date|given_names|paternal_surname|passport|address|dni|ruc|whatsapp|full_name)($|_)';

    public const MONEY_COLUMNS = '(amount|price|cost|total|balance|salary|fee|commission|credit_limit|mrr)';

    public const POLICIES = [
        Reservation::class => ReservationPolicy::class,
        Quote::class => QuotePolicy::class,
        Client::class => ClientPolicy::class,
        ClientContact::class => ClientContactPolicy::class,
        Lead::class => LeadPolicy::class,
        CorporateTraveler::class => CorporateTravelerPolicy::class,
        Passenger::class => PassengerPolicy::class,
        Guide::class => GuidePolicy::class,
        Driver::class => DriverPolicy::class,
        CashAdvance::class => CashAdvancePolicy::class,
        CashAdvanceExpense::class => CashAdvanceExpensePolicy::class,
        RoomingSend::class => RoomingSendPolicy::class,
        Receivable::class => ReceivablePolicy::class,
        Payment::class => PaymentPolicy::class,
        Invoice::class => InvoicePolicy::class,
        InvoiceLine::class => InvoiceLinePolicy::class,
        Payable::class => PayablePolicy::class,
        EcommerceOrder::class => EcommerceOrderPolicy::class,
        EcommercePassenger::class => EcommercePassengerPolicy::class,
        Provider::class => ProviderPolicy::class,
        ProviderContact::class => ProviderContactPolicy::class,
    ];

    public const PENDING = [
        'addon_prices',
        'addons',
        'booking_cancellations',
        'booking_changes',
        'booking_corporate_approvals',
        'booking_cost_allocations',
        'booking_in_trip_offers',
        'booking_reservation_services',
        'booking_reservation_web_addons',
        'booking_reservation_web_snapshots',
        'booking_trip_items',
        'catalog_accommodation_room_types',
        'catalog_allotment_charges',
        'catalog_itinerary_items',
        'catalog_leg_tours',
        'catalog_pax_rules',
        'catalog_pickup_points',
        'catalog_product_addons',
        'catalog_product_b2b_rates',
        'catalog_product_config_options',
        'catalog_product_items',
        'catalog_rate_prices',
        'catalog_rates',
        'catalog_service_cost_history',
        'catalog_services',
        'catalog_transport_options',
        'catalog_transport_vehicles',
        'channel_b2b_agencies',
        'channel_b2b_credit_exceptions',
        'channel_b2b_credit_movements',
        'channel_b2b_settlement_requests',
        'channel_ecom_order_lines',
        'channel_ecom_payment_attempts',
        'channel_ota_bookings',
        'channel_ota_connections',
        'channel_ota_product_mappings',
        'channel_ota_settlement_lines',
        'channel_ota_settlements',
        'channel_pax_feedback',
        'channel_portal_access_links',
        'cms_template_purchases',
        'collab_approval_requests',
        'collab_approval_rules',
        'collab_channel_accounts',
        'collab_conversations',
        'collab_reply_templates',
        'crm_corporate_cost_centers',
        'crm_corporate_portal_users',
        'crm_lead_qualifications',
        'crm_opportunities',
        'crm_review_requests',
        'crm_sales_targets',
        'fin_bank_lines',
        'fin_cash_counts',
        'fin_cash_replenishments',
        'fin_cash_sessions',
        'fin_commissions',
        'fin_corporate_statements',
        'fin_credit_note_requests',
        'fin_expense_receipts',
        'fin_fx_revaluations',
        'fin_gateway_accounts',
        'fin_gift_card_movements',
        'fin_gift_cards',
        'fin_payable_payouts',
        'fin_payment_applications',
        'fin_payment_fees',
        'fin_payment_links',
        'fin_receivable_reminders',
        'fin_settlements',
        'fin_treasury_accounts',
        'fin_treasury_movements',
        'fin_treasury_settings',
        'fin_treasury_transfers',
        'iam_sedes',
        'iam_users',
        'mkt_automation_enrollments',
        'mkt_campaign_recipients',
        'mkt_campaign_tests',
        'mkt_contacts_subscribers',
        'mkt_email_blocks',
        'mkt_recovery_attempts',
        'notif_event_rules',
        'notif_messages',
        'notif_pax_message_templates',
        'ops_assignments',
        'ops_shared_departures',
        'ops_travel_doc_contacts',
        'ops_travel_doc_items',
        'password_reset_tokens',
        'plans',
        'platform_access_passes',
        'platform_ai_credit_packs',
        'platform_blog_comments',
        'platform_credit_notes',
        'platform_demo_requests',
        'platform_invoice_lines',
        'platform_invoices',
        'platform_landing_chat_sessions',
        'platform_marketplace_listings',
        'platform_marketplace_orders',
        'platform_marketplace_partnerships',
        'platform_marketplace_settlements',
        'platform_metrics_daily',
        'platform_newsletter_subscribers',
        'platform_showcase_agencies',
        'platform_showcase_bookings',
        'platform_showcase_listings',
        'platform_site_templates',
        'platform_users',
        'quote_approvals',
        'quote_external_offers',
        'quote_items',
        'quote_versions',
        'subscription_items',
        'subscriptions',
        'supplier_invoices',
        'supplier_rate_requests',
        'supplier_request_responses',
        'sys_ai_requests',
        'tenants',
    ];

    public static function register(): void
    {
        foreach (self::POLICIES as $model => $policy) {
            Gate::policy($model, $policy);
        }
    }
}
