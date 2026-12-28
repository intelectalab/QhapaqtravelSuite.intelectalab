<?php

declare(strict_types=1);

namespace App\Domain\Shared\Jobs;

use App\Jobs\AccessPassReminder;
use App\Jobs\AggregatePlatformWebAnalytics;
use App\Jobs\AggregateWebAnalytics;
use App\Jobs\AiCreditsLow;
use App\Jobs\AlertClaimDeadlines;
use App\Jobs\ApprovalSlaCheck;
use App\Jobs\CashDepositAlerts;
use App\Jobs\CatalogValidityAlerts;
use App\Jobs\CheckPlatformCertificates;
use App\Jobs\CheckPushReceipts;
use App\Jobs\CloseTrials;
use App\Jobs\ConsolidateUsage;
use App\Jobs\DeliverGiftCards;
use App\Jobs\DetectPendingSupplierServices;
use App\Jobs\DispatchScheduledCampaigns;
use App\Jobs\EvaluateMinimumGroup;
use App\Jobs\ExpireAccessPasses;
use App\Jobs\ExpireAiPacks;
use App\Jobs\ExpireApiKeys;
use App\Jobs\ExpireAvailabilityHolds;
use App\Jobs\ExpireGiftCards;
use App\Jobs\ExpireInTripOffers;
use App\Jobs\ExpireQuotes;
use App\Jobs\ExpireSupplierAlternativeHolds;
use App\Jobs\ExpireTenantBackups;
use App\Jobs\ExpireUnconfirmedAssignments;
use App\Jobs\ExpireWidgetHandoffs;
use App\Jobs\GrantMonthlyAiCredits;
use App\Jobs\InboxFirstResponseSla;
use App\Jobs\LeadResponseSla;
use App\Jobs\MaintainMonthlyPartitions;
use App\Jobs\MarkB2bAgreementsExpired;
use App\Jobs\MarketplaceSettlements;
use App\Jobs\MarkExpiredProviderContracts;
use App\Jobs\MarkOverdueReceivables;
use App\Jobs\MonitorIncidentSla;
use App\Jobs\NotifyUpcomingTrips;
use App\Jobs\PollAgencyMailbox;
use App\Jobs\PublishOtaAvailability;
use App\Jobs\PurgeChatSessions;
use App\Jobs\PurgeIdempotencyKeys;
use App\Jobs\PurgeSiteImages;
use App\Jobs\PurgeWebhookDeliveries;
use App\Jobs\RecalculateB2bCredit;
use App\Jobs\ReconcileThirdPartyBookings;
use App\Jobs\RecoverAbandonedSignups;
use App\Jobs\RefreshFxRates;
use App\Jobs\RelayOutbox;
use App\Jobs\ReleaseAllotments;
use App\Jobs\ReleaseDueAlerts;
use App\Jobs\ReleasePayLaterHolds;
use App\Jobs\RemindCrmActivities;
use App\Jobs\RemindPendingSupplierRequests;
use App\Jobs\RemindTravelDocuments;
use App\Jobs\RenewCertificates;
use App\Jobs\RenewSubscriptions;
use App\Jobs\ResourceDocumentAlerts;
use App\Jobs\RetryFailedCharges;
use App\Jobs\RetryFailedConversions;
use App\Jobs\RetryIntegrationErrors;
use App\Jobs\RetryPlatformConversions;
use App\Jobs\RunAutomations;
use App\Jobs\RunQuoteFollowUps;
use App\Jobs\RunScheduledTenantBackups;
use App\Jobs\SalesTargetsPendingClose;
use App\Jobs\SchedulePaxMessages;
use App\Jobs\ScheduleRecoveryAttempts;
use App\Jobs\SendCorporateStatements;
use App\Jobs\SendDueReviewRequests;
use App\Jobs\SendLandingNewsletter;
use App\Jobs\SendPaymentReminders;
use App\Jobs\SendScheduledReports;
use App\Jobs\SeoNightlyAudit;
use App\Jobs\SharedDepartureMinimum;
use App\Jobs\ShowcaseMonthlyFees;
use App\Jobs\ShowcaseReminder;
use App\Jobs\SnapshotPlatformMetrics;
use App\Jobs\SyncExternalReviews;
use App\Jobs\SyncSupplierAdapters;
use App\Jobs\TransferValidationWatch;
use App\Jobs\TreasuryCashFlowSnapshot;
use App\Jobs\TreasuryOpenSessionCheck;
use App\Jobs\VerifyDomains;
use App\Jobs\VerifyWidgetDomain;
use App\Jobs\VoucherDeadlineAlerts;
use App\Jobs\WarnExpiringCards;

final class JobCatalog
{
    public const TENANT = [
        'JOB-01' => ['class' => ExpireAvailabilityHolds::class, 'name' => 'Liberar cupos separados vencidos', 'cron' => '*/5 * * * *', 'label' => 'cada 5 min', 'queue' => 'critical'],
        'JOB-02' => ['class' => ExpireQuotes::class, 'name' => 'Marcar cotizaciones vencidas', 'cron' => '5 0 * * *', 'label' => 'diario 00:05', 'queue' => 'default'],
        'JOB-03' => ['class' => SendPaymentReminders::class, 'name' => 'Recordatorios de pago', 'cron' => '0 9 * * *', 'label' => 'diario 09:00', 'queue' => 'notifications'],
        'JOB-04' => ['class' => RemindCrmActivities::class, 'name' => 'Recordatorio de actividades CRM', 'cron' => '0 * * * *', 'label' => 'cada hora', 'queue' => 'notifications'],
        'JOB-05' => ['class' => NotifyUpcomingTrips::class, 'name' => 'Notificar próximos viajes (48 h)', 'cron' => '0 5 * * *', 'label' => 'diario 05:00', 'queue' => 'notifications'],
        'JOB-06' => ['class' => DetectPendingSupplierServices::class, 'name' => 'Detectar reservas pendientes de proveedor', 'cron' => '0 */2 * * *', 'label' => 'cada 2 h', 'queue' => 'default'],
        'JOB-07' => ['class' => SyncSupplierAdapters::class, 'name' => 'Sincronizar proveedores (adapters)', 'cron' => '0 */6 * * *', 'label' => 'cada 6 h', 'queue' => 'integrations'],
        'JOB-08' => ['class' => SendScheduledReports::class, 'name' => 'Reportes programados (gerencia)', 'cron' => '0 7 * * 1', 'label' => 'lunes 07:00', 'queue' => 'reports'],
        'JOB-09' => ['class' => ExpireUnconfirmedAssignments::class, 'name' => 'Expirar asignaciones no confirmadas', 'cron' => '*/30 * * * *', 'label' => 'cada 30 min', 'queue' => 'default'],
        'JOB-10' => ['class' => ReleaseAllotments::class, 'name' => 'Liberar cupos con plazo de devolución vencido', 'cron' => '15 0 * * *', 'label' => 'diario 00:15', 'queue' => 'default'],
        'JOB-11' => ['class' => RemindTravelDocuments::class, 'name' => 'Recordatorio de documentos de viaje', 'cron' => '0 8 * * *', 'label' => 'diario 08:00', 'queue' => 'notifications'],
        'JOB-12' => ['class' => MarkOverdueReceivables::class, 'name' => 'Marcar cuentas por cobrar vencidas', 'cron' => '5 0 * * *', 'label' => 'diario 00:05', 'queue' => 'low'],
        'JOB-13' => ['class' => RelayOutbox::class, 'name' => 'Publicar eventos del outbox', 'cron' => '* * * * *', 'label' => 'cada minuto', 'queue' => 'integrations'],
        'JOB-14' => ['class' => MarkExpiredProviderContracts::class, 'name' => 'Vencer contratos de proveedores', 'cron' => '10 0 * * *', 'label' => 'diario 00:10', 'queue' => 'default'],
        'JOB-15' => ['class' => AlertClaimDeadlines::class, 'name' => 'Plazos del Libro de Reclamaciones', 'cron' => '0 8 * * *', 'label' => 'diario 08:00', 'queue' => 'notifications'],
        'JOB-16' => ['class' => MonitorIncidentSla::class, 'name' => 'SLA de incidencias', 'cron' => '*/5 * * * *', 'label' => 'cada 5 min', 'queue' => 'critical'],
        'JOB-17' => ['class' => ExpireSupplierAlternativeHolds::class, 'name' => 'Vencer alternativas de proveedores', 'cron' => '20 0 * * *', 'label' => 'diario 00:20', 'queue' => 'default'],
        'JOB-18' => ['class' => SchedulePaxMessages::class, 'name' => 'Programar y enviar mensajes al pasajero', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'notifications'],
        'JOB-19' => ['class' => ReleasePayLaterHolds::class, 'name' => 'Liberar reservas de pagar después', 'cron' => '*/5 * * * *', 'label' => 'cada 5 min', 'queue' => 'critical'],
        'JOB-20' => ['class' => SendDueReviewRequests::class, 'name' => 'Enviar invitaciones a reseñar', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'notifications'],
        'JOB-21' => ['class' => ExpireWidgetHandoffs::class, 'name' => 'Vencer traspasos del widget', 'cron' => '0 * * * *', 'label' => 'cada hora', 'queue' => 'low'],
        'JOB-22' => ['class' => DispatchScheduledCampaigns::class, 'name' => 'Enviar campañas programadas', 'cron' => '* * * * *', 'label' => 'cada minuto', 'queue' => 'default'],
        'JOB-23' => ['class' => ReleaseDueAlerts::class, 'name' => 'Avisar cupos por devolver', 'cron' => '0 7 * * *', 'label' => 'diario 07:00', 'queue' => 'notifications'],
        'JOB-24' => ['class' => ResourceDocumentAlerts::class, 'name' => 'Licencias y SOAT por vencer', 'cron' => '30 7 * * *', 'label' => 'diario 07:30', 'queue' => 'notifications'],
        'JOB-25' => ['class' => CatalogValidityAlerts::class, 'name' => 'Contratos, servicios y tarifas por vencer', 'cron' => '45 7 * * *', 'label' => 'diario 07:45', 'queue' => 'notifications'],
        'JOB-26' => ['class' => RemindPendingSupplierRequests::class, 'name' => 'Recordar solicitudes a proveedores', 'cron' => '0 9,15 * * *', 'label' => 'diario 09:00 y 15:00', 'queue' => 'notifications'],
        'JOB-27' => ['class' => ApprovalSlaCheck::class, 'name' => 'Plazos de aprobaciones', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'notifications'],
        'JOB-28' => ['class' => InboxFirstResponseSla::class, 'name' => 'Primera respuesta de la bandeja', 'cron' => '*/5 * * * *', 'label' => 'cada 5 min', 'queue' => 'notifications'],
        'JOB-LEAD-1' => ['class' => LeadResponseSla::class, 'name' => 'Primera respuesta de las consultas', 'cron' => '*/5 * * * *', 'label' => 'cada 5 min', 'queue' => 'notifications'],
        'JOB-29' => ['class' => RunAutomations::class, 'name' => 'Ejecutar automatizaciones de marketing', 'cron' => '15 * * * *', 'label' => 'cada hora', 'queue' => 'notifications'],
        'JOB-32' => ['class' => VoucherDeadlineAlerts::class, 'name' => 'Servicios próximos sin voucher', 'cron' => '0 8 * * *', 'label' => 'diario 08:00', 'queue' => 'notifications'],
        'JOB-31' => ['class' => CashDepositAlerts::class, 'name' => 'Efectivo sin depositar', 'cron' => '0 10 * * *', 'label' => 'diario 10:00', 'queue' => 'notifications'],
        'JOB-30' => ['class' => EvaluateMinimumGroup::class, 'name' => 'Evaluar grupo mínimo de salidas', 'cron' => '0 6 * * *', 'label' => 'diario 06:00', 'queue' => 'default'],
        'JOB-33' => ['class' => RetryIntegrationErrors::class, 'name' => 'Reintentar errores de integración', 'cron' => '*/5 * * * *', 'label' => 'cada 5 min', 'queue' => 'integrations'],
        'JOB-34' => ['class' => ScheduleRecoveryAttempts::class, 'name' => 'Recuperar carritos y cotizaciones sin respuesta', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'notifications'],
        'JOB-COT-1' => ['class' => RunQuoteFollowUps::class, 'name' => 'Seguimiento de cotizaciones enviadas', 'cron' => '10,40 * * * *', 'label' => 'cada 30 min', 'queue' => 'notifications'],
        'JOB-35' => ['class' => SalesTargetsPendingClose::class, 'name' => 'Metas vencidas por cerrar', 'cron' => '0 8 * * *', 'label' => 'diario 08:00', 'queue' => 'low'],
        'JOB-36' => ['class' => ExpireGiftCards::class, 'name' => 'Vencer vales de regalo', 'cron' => '25 0 * * *', 'label' => 'diario 00:25', 'queue' => 'default'],
        'JOB-37' => ['class' => SendCorporateStatements::class, 'name' => 'Enviar estados de cuenta corporativos', 'cron' => '0 7 * * *', 'label' => 'diario 07:00', 'queue' => 'notifications'],
        'JOB-39' => ['class' => DeliverGiftCards::class, 'name' => 'Enviar vales de regalo programados', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'notifications'],
        'JOB-40' => ['class' => RunScheduledTenantBackups::class, 'name' => 'Respaldos programados de la agencia', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'reports'],
        'JOB-41' => ['class' => ExpireTenantBackups::class, 'name' => 'Vencer respaldos descargables', 'cron' => '35 0 * * *', 'label' => 'diario 00:35', 'queue' => 'low'],
        'JOB-38' => ['class' => RefreshFxRates::class, 'name' => 'Actualizar el tipo de cambio del día', 'cron' => '0 8 * * *', 'label' => 'diario 08:00', 'queue' => 'integrations'],
        'JOB-TES-1' => ['class' => TreasuryOpenSessionCheck::class, 'name' => 'Cajas chicas sin abrir', 'cron' => '0 10 * * *', 'label' => 'diario 10:00', 'queue' => 'low'],
        'JOB-TES-2' => ['class' => TreasuryCashFlowSnapshot::class, 'name' => 'Foto del flujo de caja proyectado', 'cron' => '0 6 * * *', 'label' => 'diario 06:00', 'queue' => 'reports'],
        'JOB-TRAMOS-1' => ['class' => ExpireInTripOffers::class, 'name' => 'Vencer ofertas de venta en ruta', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'default'],
        'JOB-PUSH-1' => ['class' => CheckPushReceipts::class, 'name' => 'Recibos de push de Expo', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'notifications'],
        'JOB-BANDEJA-1' => ['class' => PollAgencyMailbox::class, 'name' => 'Leer el buzón de correo de la agencia', 'cron' => '*/5 * * * *', 'label' => 'cada 5 min', 'queue' => 'integrations'],
        'JOB-SITIO-1' => ['class' => TransferValidationWatch::class, 'name' => 'Vigilar transferencias por validar', 'cron' => '*/15 * * * *', 'label' => 'cada 15 min', 'queue' => 'notifications'],
        'JOB-WEB-1' => ['class' => VerifyWidgetDomain::class, 'name' => 'Verificar dominios del widget', 'cron' => '*/10 * * * *', 'label' => 'cada 10 min', 'queue' => 'low'],
        'JOB-WEB-2' => ['class' => VerifyDomains::class, 'name' => 'Verificar dominios propios y emitir SSL', 'cron' => '*/10 * * * *', 'label' => 'cada 10 min', 'queue' => 'default'],
        'JOB-WEB-3' => ['class' => RenewCertificates::class, 'name' => 'Renovar certificados SSL', 'cron' => '30 3 * * *', 'label' => 'diario 03:30', 'queue' => 'default'],
        'JOB-WEB-5' => ['class' => AggregateWebAnalytics::class, 'name' => 'Sumar las visitas del sitio', 'cron' => '0 * * * *', 'label' => 'cada hora; a las 03:00 también el día anterior', 'queue' => 'reports'],
        'JOB-WEB-4' => ['class' => SeoNightlyAudit::class, 'name' => 'Auditoría SEO nocturna', 'cron' => '0 2 * * *', 'label' => 'diario 02:00', 'queue' => 'reports'],
        'JOB-WEB-6' => ['class' => PurgeSiteImages::class, 'name' => 'Borrar imágenes quitadas de la galería del sitio', 'cron' => '20 3 * * *', 'label' => 'diario 03:20', 'queue' => 'low'],
        'JOB-RES-1' => ['class' => SyncExternalReviews::class, 'name' => 'Sincronizar reseñas externas', 'cron' => '0 */6 * * *', 'label' => 'cada 6 h', 'queue' => 'integrations'],
        'JOB-IA-1' => ['class' => GrantMonthlyAiCredits::class, 'name' => 'Asignar créditos de IA del mes', 'cron' => '5 0 1 * *', 'label' => 'mensual, día 1 00:05', 'queue' => 'default'],
        'JOB-IA-2' => ['class' => AiCreditsLow::class, 'name' => 'Avisar créditos de IA por agotarse', 'cron' => '0 9 * * *', 'label' => 'diario 09:00', 'queue' => 'notifications'],
        'JOB-IA-3' => ['class' => ExpireAiPacks::class, 'name' => 'Vencer paquetes de créditos de IA con 12 meses', 'cron' => '15 0 * * *', 'label' => 'diario 00:15', 'queue' => 'low'],
        'JOB-B2B-1' => ['class' => MarkB2bAgreementsExpired::class, 'name' => 'Avisar convenios B2B por vencer y vencidos', 'cron' => '10 0 * * *', 'label' => 'diario 00:10', 'queue' => 'low'],
        'JOB-B2B-2' => ['class' => RecalculateB2bCredit::class, 'name' => 'Cuadrar el crédito B2B con sus movimientos', 'cron' => '40 0 * * *', 'label' => 'diario 00:40', 'queue' => 'low'],
        'JOB-SAL-1' => ['class' => SharedDepartureMinimum::class, 'name' => 'Avisar salidas compartidas sin el mínimo de pasajeros', 'cron' => '15 * * * *', 'label' => 'cada hora, minuto 15', 'queue' => 'notifications'],
        'JOB-INV-1' => ['class' => ReconcileThirdPartyBookings::class, 'name' => 'Conciliar reservas con proveedores externos', 'cron' => '20 5 * * *', 'label' => 'diario 05:20', 'queue' => 'integrations'],
        'JOB-SEG-1' => ['class' => RetryFailedConversions::class, 'name' => 'Reintentar conversiones y depurar envíos antiguos', 'cron' => '*/15 * * * *', 'label' => 'cada 15 minutos', 'queue' => 'integrations'],
        'JOB-OTA-1' => ['class' => PublishOtaAvailability::class, 'name' => 'Publicar disponibilidad y precios en las OTAs', 'cron' => '*/30 * * * *', 'label' => 'cada 30 minutos', 'queue' => 'integrations'],
    ];

    public const PLATFORM = [
        'PLT-01' => ['class' => RenewSubscriptions::class, 'name' => 'Renovar suscripciones', 'cron' => '0 6 * * *', 'label' => 'diario 06:00', 'queue' => 'critical'],
        'PLT-02' => ['class' => RetryFailedCharges::class, 'name' => 'Reintentar cobros fallidos', 'cron' => '0 10 * * *', 'label' => 'diario 10:00', 'queue' => 'critical'],
        'PLT-03' => ['class' => CloseTrials::class, 'name' => 'Avisos y cierre de pruebas', 'cron' => '0 8 * * *', 'label' => 'diario 08:00', 'queue' => 'default'],
        'PLT-04' => ['class' => WarnExpiringCards::class, 'name' => 'Tarjetas por vencer', 'cron' => '0 9 1 * *', 'label' => 'mensual, día 1', 'queue' => 'low'],
        'PLT-05' => ['class' => ConsolidateUsage::class, 'name' => 'Consolidar uso', 'cron' => '15 0 * * *', 'label' => 'diario 00:15', 'queue' => 'reports'],
        'PLT-06' => ['class' => SnapshotPlatformMetrics::class, 'name' => 'Foto de métricas', 'cron' => '0 1 * * *', 'label' => 'diario 01:00', 'queue' => 'reports'],
        'PLT-07' => ['class' => ExpireApiKeys::class, 'name' => 'Vencer llaves de API', 'cron' => '30 0 * * *', 'label' => 'diario 00:30', 'queue' => 'low'],
        'PLT-08' => ['class' => PurgeWebhookDeliveries::class, 'name' => 'Depurar entregas de webhooks', 'cron' => '45 0 * * *', 'label' => 'diario 00:45', 'queue' => 'low'],
        'PLT-09' => ['class' => MaintainMonthlyPartitions::class, 'name' => 'Crear particiones mensuales', 'cron' => '30 1 1 * *', 'label' => 'mensual, día 1 01:30', 'queue' => 'low'],
        'PLT-10' => ['class' => PurgeIdempotencyKeys::class, 'name' => 'Borrar claves de repetición vencidas', 'cron' => '40 * * * *', 'label' => 'cada hora, minuto 40', 'queue' => 'low'],
        'PLT-VIT-1' => ['class' => ShowcaseMonthlyFees::class, 'name' => 'Facturar cargos de la vitrina', 'cron' => '0 4 1 * *', 'label' => 'mensual, día 1 04:00', 'queue' => 'critical'],
        'PLT-VIS-1' => ['class' => AggregatePlatformWebAnalytics::class, 'name' => 'Sumar las visitas de la vitrina y el blog', 'cron' => '0 * * * *', 'label' => 'cada hora; a las 03:00 también el día anterior', 'queue' => 'reports'],
        'PLT-LND-1' => ['class' => SendLandingNewsletter::class, 'name' => 'Enviar el boletín mensual de la landing', 'cron' => '0 10 1 * *', 'label' => 'mensual, día 1 10:00', 'queue' => 'notifications'],
        'PLT-LND-2' => ['class' => PurgeChatSessions::class, 'name' => 'Borrar conversaciones vencidas del chatbot', 'cron' => '50 0 * * *', 'label' => 'diario 00:50', 'queue' => 'low'],
        'PLT-LND-3' => ['class' => RecoverAbandonedSignups::class, 'name' => 'Recordar registros de agencias sin terminar', 'cron' => '*/10 * * * *', 'label' => 'cada 10 min', 'queue' => 'notifications'],
        'PLT-VIT-2' => ['class' => ShowcaseReminder::class, 'name' => 'Recordar salidas de mañana de la vitrina', 'cron' => '0 18 * * *', 'label' => 'diario 18:00', 'queue' => 'notifications'],
        'PLT-VIT-3' => ['class' => ExpireAccessPasses::class, 'name' => 'Vencer pases y cerrar su solo lectura', 'cron' => '20 0 * * *', 'label' => 'diario 00:20', 'queue' => 'default'],
        'PLT-VIT-4' => ['class' => AccessPassReminder::class, 'name' => 'Avisar pases por terminar', 'cron' => '15 9 * * *', 'label' => 'diario 09:15', 'queue' => 'notifications'],
        'PLT-SEG-1' => ['class' => RetryPlatformConversions::class, 'name' => 'Reintentar conversiones de la vitrina', 'cron' => '*/15 * * * *', 'label' => 'cada 15 minutos', 'queue' => 'integrations'],
        'PLT-WEB-1' => ['class' => CheckPlatformCertificates::class, 'name' => 'Revisar el vencimiento de los certificados', 'cron' => '0 7 * * *', 'label' => 'diario 07:00', 'queue' => 'low'],
        'PLT-MKP-1' => ['class' => MarketplaceSettlements::class, 'name' => 'Liquidar el mercado entre agencias y facturar su tarifa', 'cron' => '30 4 * * *', 'label' => 'diario 04:30; liquida los periodos ya cerrados', 'queue' => 'critical'],
    ];

    public static function forClass(string $class): ?array
    {
        foreach ([...self::TENANT, ...self::PLATFORM] as $code => $job) {
            if ($job['class'] === $class) {
                return ['code' => $code, ...$job];
            }
        }

        return null;
    }
}
