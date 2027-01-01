declare namespace App.Domains.Announcement.Application.Data {
export type AddAnnouncementRecipientsData = {
user_ids: Array<string>;
new_from_targeting: boolean;
};
export type AdminAnnouncementData = {
id: string;
title: string;
body: string;
body_html: string;
status: 'draft' | 'sent' | 'withdrawn';
status_label: string;
target_profiles: Array<string>;
target_users: Array<App.Domains.Announcement.Application.Data.AnnouncementUserData>;
attachments: Array<App.Domains.Announcement.Application.Data.AnnouncementAttachmentData>;
created_by_name: string | null;
sent_by_name: string | null;
sent_at: string | null;
withdrawn_at: string | null;
last_reminded_at: string | null;
last_reminder_note: string | null;
recipients_count: number;
read_count: number;
remindable_unread_count: number;
};
export type AdminAnnouncementListItemData = {
id: string;
title: string;
status: 'draft' | 'sent' | 'withdrawn';
status_label: string;
created_by_name: string | null;
sent_at: string | null;
recipients_count: number;
read_count: number;
};
export type AdminAnnouncementPageData = {
announcements: Array<App.Domains.Announcement.Application.Data.AdminAnnouncementListItemData>;
pagination: App.Shared.Data.PaginationData;
};
export type AnnouncementAttachmentData = {
id: string;
original_name: string;
mime_type: string;
size: number;
};
export type AnnouncementDuplicateData = {
announcement: App.Domains.Announcement.Application.Data.AdminAnnouncementData;
skipped_attachments: number;
};
export type AnnouncementRecipientData = {
id: string;
user_id: string;
name: string | null;
profil: string;
read_at: string | null;
emailed_at: string | null;
email_skipped: 'no_address' | 'opted_out' | 'failed' | null;
reminded_count: number;
is_active: boolean;
added_at: string | null;
};
export type AnnouncementRecipientPageData = {
recipients: Array<App.Domains.Announcement.Application.Data.AnnouncementRecipientData>;
pagination: App.Shared.Data.PaginationData;
};
export type AnnouncementUserData = {
id: string;
name: string;
profil: string;
has_email: boolean;
is_recipient: boolean;
};
export type MyAnnouncementData = {
id: string;
title: string;
body_html: string;
sent_at: string;
read_at: string | null;
attachments: Array<App.Domains.Announcement.Application.Data.AnnouncementAttachmentData>;
};
export type MyAnnouncementListItemData = {
id: string;
title: string;
sent_at: string;
is_read: boolean;
};
export type MyAnnouncementPageData = {
announcements: Array<App.Domains.Announcement.Application.Data.MyAnnouncementListItemData>;
pagination: App.Shared.Data.PaginationData;
};
export type PreviewRecipientsData = {
target_profiles: Array<string>;
target_user_ids: Array<string>;
};
export type RecipientPreviewData = {
total: number;
with_email: number;
};
export type RemindAnnouncementData = {
recipient_ids: Array<string> | null;
note: string | null;
};
export type SaveAnnouncementData = {
title: string;
body: string | null;
target_profiles: Array<string>;
target_user_ids: Array<string>;
};
export type UnreadAnnouncementsData = {
count: number;
only_id: string | null;
};
}
declare namespace App.Domains.Announcement.Domain.Enums {
export type AnnouncementStatus = 'draft' | 'sent' | 'withdrawn';
}
declare namespace App.Domains.Audit.Application.Data {
export type ActivityEntryData = {
id: number;
event: string | null;
event_label: string | null;
actor: string | null;
causer_id: string | null;
description: string;
subject_type: string | null;
subject_id: string | null;
subject_profil: string | null;
ip: string | null;
changes: Record<string, { from: unknown; to: unknown }> | null;
created_at: string;
};
export type ActivityEventOptionData = {
value: string;
label: string;
group: string;
};
export type ActivityLogPageData = {
entries: Array<App.Domains.Audit.Application.Data.ActivityEntryData>;
pagination: App.Shared.Data.PaginationData;
events: Array<App.Domains.Audit.Application.Data.ActivityEventOptionData>;
};
}
declare namespace App.Domains.Audit.Domain.Enums {
export type ActivityEvent = 'auth.login' | 'auth.login_failed' | 'auth.logout' | 'auth.session_revoked' | 'auth.other_sessions_revoked' | 'auth.password_changed' | 'auth.password_reset' | 'booking.created' | 'booking.enrollment_submitted' | 'booking.enrollment_corrected' | 'booking.enrollment_link_renewed' | 'booking.enrollment_id_document_purged' | 'booking.updated' | 'booking.deleted' | 'booking.driver_assigned' | 'booking.driver_removed' | 'booking.status_changed' | 'booking.reopened' | 'booking.accepted' | 'booking.started' | 'booking.completed' | 'booking.cancelled' | 'booking.expired' | 'booking.subscription_revoked' | 'booking.subscription_transferred' | 'booking.subscription_terminated' | 'booking.renewed' | 'booking.client_accepted' | 'booking.quote_generated' | 'booking.quotes_purged' | 'account.created' | 'account.updated' | 'account.status_changed' | 'account.password_set' | 'account.deleted' | 'account.role_created' | 'account.role_updated' | 'account.role_deleted' | 'driver.availability_changed' | 'driver.contract_updated' | 'driver.contract_ended' | 'driver.contract_deleted' | 'driver.contract_reopened' | 'driver.contract_start_confirmed' | 'driver.contract_start_postponed' | 'leave.requested' | 'leave.approved' | 'leave.rejected' | 'leave.ended' | 'leave.added' | 'leave.corrected' | 'leave.deleted' | 'leave.started' | 'vehicle.created' | 'vehicle.updated' | 'vehicle.status_changed' | 'vehicle.deleted' | 'vehicle.paused' | 'vehicle.pause_ended' | 'vehicle.pause_cancelled' | 'vehicle.contract_created' | 'vehicle.contract_updated' | 'vehicle.contract_invested_amount_updated' | 'vehicle.contract_deleted' | 'vehicle.contract_activated' | 'vehicle.contract_target_reached' | 'vehicle.contract_completed' | 'vehicle.internal_assignment_created' | 'vehicle.internal_assignment_ended' | 'vehicle.preparation_step_done' | 'vehicle.preparation_step_undone' | 'vehicle.preparation_step_redated' | 'vehicle.preparation_step_added' | 'vehicle.preparation_step_renamed' | 'vehicle.preparation_step_removed' | 'vehicle.preparation_proof_attached' | 'vehicle.preparation_proof_removed' | 'payment.created' | 'payment.updated' | 'payment.validated' | 'payment.cancelled' | 'payment.deleted' | 'payment.disbursement_recorded' | 'payment.disbursement_updated' | 'payment.disbursement_cancelled' | 'payment.daily_generated' | 'payment.period_generated' | 'payment.batch_validated' | 'payment.batch_cancelled' | 'payment.cancelled_purged' | 'payment.commission_cancelled' | 'remuneration_statement.generated' | 'remuneration_statement.validated' | 'remuneration_statement.sent' | 'remuneration_statement.send_requested' | 'remuneration_statement.cancelled' | 'remuneration_statement.purged' | 'announcement.sent' | 'announcement.reminded' | 'announcement.recipients_added' | 'announcement.duplicated' | 'announcement.withdrawn' | 'announcement.deleted' | 'settings.pricing_updated' | 'settings.contract_terms_updated' | 'settings.preparation_steps_updated' | 'settings.glossary_term_created' | 'settings.glossary_term_updated' | 'settings.glossary_term_shown' | 'settings.glossary_term_hidden' | 'settings.glossary_term_deleted' | 'settings.faq_section_created' | 'settings.faq_section_renamed' | 'settings.faq_section_moved' | 'settings.faq_section_deleted' | 'settings.faq_entry_created' | 'settings.faq_entry_updated' | 'settings.faq_entry_shown' | 'settings.faq_entry_hidden' | 'settings.faq_entry_moved' | 'settings.faq_entry_deleted' | 'settings.popular_place_added' | 'settings.popular_place_updated' | 'settings.popular_place_removed';
}
declare namespace App.Domains.Booking.Application.Data {
export type AdminBookingChildData = {
id: string;
booking_number: string;
pickup_at: string;
status: App.Domains.Booking.Domain.Enums.BookingStatus;
driver_name: string | null;
trip_type: 'go' | 'return';
};
export type AdminBookingDetailData = {
id: string;
booking_number: string;
status: App.Domains.Booking.Domain.Enums.BookingStatus;
kind: App.Domains.Booking.Domain.Enums.BookingKind;
kind_label: string;
client_name: string | null;
phone: string | null;
user_name: string | null;
user_email: string | null;
from_location: string;
to_location: string;
from_lat: number | null;
from_lng: number | null;
to_lat: number | null;
to_lng: number | null;
distance: number | null;
pickup_at: string;
return_time: string | null;
round_trip: boolean;
is_return: boolean;
days: number;
passengers: number;
week_days: App.Domains.Booking.Domain.Enums.WeekDays | null;
circulation_days: number[] | null;
circulation_days_label: string | null;
special_requests: string | null;
tourist_circuit_name: string | null;
base_price: number;
raw_price: number;
total_price: number;
discount: number;
promo_code: string | null;
commission: number | null;
driver_earning: number | null;
commission_preview: number;
driver_earning_preview: number;
driver_id: string | null;
driver_name: string | null;
driver_phone: string | null;
subscription_driver_name: string | null;
subscription_driver_id: string | null;
is_recurring: boolean;
parent_booking_id: string | null;
parent_booking_number: string | null;
remaining_days: number;
subscription_end_date: string | null;
child_bookings_count: number;
child_bookings: Array<App.Domains.Booking.Application.Data.AdminBookingChildData>;
upcoming_days: Array<App.Domains.Booking.Application.Data.UpcomingSubscriptionDayData>;
is_revoked: boolean;
revoked_at: string | null;
started_at: string | null;
completed_at: string | null;
cancelled_at: string | null;
cancellation_reason: string | null;
created_at: string;
updated_at: string;
terms_accepted_at: string | null;
terms_version: string | null;
can_be_cancelled: boolean;
allowed_statuses: Array<App.Domains.Booking.Domain.Enums.BookingStatus>;
can_assign_driver: boolean;
can_remove_driver: boolean;
can_delete: boolean;
can_reopen: boolean;
can_edit: boolean;
can_transfer_subscription: boolean;
can_terminate_subscription: boolean;
enrollment: App.Domains.Booking.Application.Data.AdminEnrollmentData | null;
can_renew: boolean;
renewed_from_id: string | null;
renewed_from_number: string | null;
renewal_id: string | null;
renewal_number: string | null;
quote_state: 'none' | 'ready' | 'expired';
quote_generated_at: string | null;
can_generate_quote: boolean;
};
export type AdminBookingDriverOptionData = {
id: string;
name: string | null;
};
export type AdminBookingListItemData = {
id: string;
booking_number: string;
kind: App.Domains.Booking.Domain.Enums.BookingKind;
kind_label: string;
client_name: string | null;
phone: string | null;
from_location: string;
to_location: string;
pickup_at: string;
base_price: number;
status: App.Domains.Booking.Domain.Enums.BookingStatus;
driver_id: string | null;
driver_name: string | null;
round_trip: boolean;
is_return: boolean;
is_revoked: boolean;
days: number;
created_at: string;
can_assign_driver: boolean;
can_remove_driver: boolean;
can_edit: boolean;
subscription_day: number | null;
subscription_total: number | null;
};
export type AdminBookingPageData = {
data: Array<App.Domains.Booking.Application.Data.AdminBookingListItemData>;
current_page: number;
last_page: number;
per_page: number;
total: number;
counts: { [key: string]: number };
days: Array<App.Shared.Data.ListDayData>;
drivers: Array<App.Domains.Booking.Application.Data.AdminBookingDriverOptionData>;
};
export type AdminDashboardData = {
total_bookings: number;
pending_bookings: number;
total_drivers: number;
active_drivers: number;
total_revenue: number;
completed_today: number;
in_progress_today: number;
cancelled_today: number;
recent_pending: Array<App.Domains.Booking.Application.Data.AdminRecentBookingData>;
top_drivers: Array<App.Domains.Booking.Application.Data.DriverRevenueData>;
};
export type AdminDayBookingData = {
id: string;
booking_number: string;
pickup_at: string;
from: string;
to: string;
client: string | null;
driver: App.Shared.Data.NamedLinkData | null;
status: App.Domains.Booking.Domain.Enums.BookingStatus;
subscription: boolean;
can_assign: boolean;
};
export type AdminEnrollmentData = {
id: string;
status: 'missing' | 'submitted';
url: string;
token_expires_at: string;
link_expired: boolean;
link_closed: boolean;
submitted_at: string | null;
client_name: string | null;
whatsapp: string | null;
email: string | null;
home_address: string | null;
kind: 'school' | 'work' | null;
school_name: string | null;
school_contact: string | null;
workplace: string | null;
work_hours: string | null;
pickup_landmark: string | null;
dropoff_landmark: string | null;
id_document_type: 'cni' | 'passport' | 'other' | null;
id_document_other: string | null;
has_id_document: boolean;
id_document_uploaded_at: string | null;
id_document_purged_at: string | null;
corrected_at: string | null;
people: Array<App.Domains.Booking.Application.Data.EnrollmentPersonData>;
};
export type AdminPopularPlaceData = {
id: string;
name: string;
landmark: string | null;
aliases: Array<string>;
lat: number;
lng: number;
is_active: boolean;
};
export type AdminPopularPlacesData = {
places: Array<App.Domains.Booking.Application.Data.AdminPopularPlaceData>;
};
export type AdminRecentBookingData = {
id: string;
booking_number: string;
client_name: string | null;
phone: string | null;
from_location: string;
to_location: string;
pickup_at: string;
total_price: number;
driver_name: string | null;
created_at: string;
};
export type AdminRenewableSubscriptionData = {
id: string;
booking_number: string;
client: string | null;
remaining_days: number;
ended_on: string | null;
can_renew: boolean;
};
export type AdminTripsData = {
from: string;
to: string;
total: number;
off_map: number;
places: Array<App.Domains.Booking.Application.Data.TripPlaceData>;
routes: Array<App.Domains.Booking.Application.Data.TripRouteData>;
};
export type AssignDriverData = {
driver_id: string;
};
export type AssignableDriverData = {
id: string;
user_id: string;
name: string | null;
phone: string | null;
active_bookings_count: number;
};
export type AssignedBookingData = {
id: string;
booking_number: string;
status: 'confirmed' | 'in_progress';
trip_type: App.Domains.Booking.Domain.Enums.TripType;
round_trip: boolean;
from_location: string;
to_location: string;
pickup_at: string;
return_time: string | null;
is_simple_return: boolean;
is_subscription_parent: boolean;
is_subscription_child: boolean;
is_revoked: boolean;
subscription_label: string;
subscription_end_date: string | null;
week_days: App.Domains.Booking.Domain.Enums.WeekDays | null;
circulation_days: number[] | null;
circulation_days_label: string | null;
days: number | null;
remaining_days: number | null;
parent_client_name: string | null;
client_name: string | null;
phone: string | null;
special_requests: string | null;
base_price: number;
distance: number | null;
subscription_index: number | null;
started_at: string | null;
can_be_cancelled: boolean;
};
export type AvailableBookingData = {
id: string;
trip_type: App.Domains.Booking.Domain.Enums.TripType;
round_trip: boolean;
from_location: string;
to_location: string;
pickup_at: string;
return_time: string | null;
is_simple_return: boolean;
is_subscription_parent: boolean;
is_subscription_child: boolean;
is_revoked: boolean;
subscription_label: string;
subscription_end_date: string | null;
week_days: App.Domains.Booking.Domain.Enums.WeekDays | null;
circulation_days: number[] | null;
circulation_days_label: string | null;
days: number | null;
remaining_days: number | null;
parent_client_name: string | null;
parent_booking_number: string | null;
parent_pickup_at: string | null;
can_be_revoked: boolean;
};
export type BookingConfirmationData = {
booking_number: string;
status: App.Domains.Booking.Domain.Enums.BookingStatus;
status_label: string;
from_location: string;
to_location: string;
pickup_date: string;
pickup_time: string;
round_trip: boolean;
return_time: string | null;
is_recurring: boolean;
days: number;
total_price: number;
enrollment_url: string | null;
};
export type BookingHistoryData = {
id: string;
booking_number: string;
status: 'completed' | 'cancelled';
from_location: string;
to_location: string;
pickup_at: string;
passengers: number;
remaining_days: number | null;
started_at: string | null;
completed_at: string | null;
cancelled_at: string | null;
cancellation_reason: string | null;
duration_seconds: number | null;
total_price: number;
commission: number;
driver_earning: number;
};
export type BookingHistoryPageData = {
data: Array<App.Domains.Booking.Application.Data.BookingHistoryData>;
current_page: number;
last_page: number;
per_page: number;
total: number;
};
export type CalculatePriceData = {
from_lng: number;
from_lat: number;
to_lng: number;
to_lat: number;
pickup_time: string | null;
return_time: string | null;
round_trip: boolean;
days: number;
};
export type CancelBookingData = {
cancellation_reason: string;
};
export type ChangeBookingStatusData = {
status: App.Domains.Booking.Domain.Enums.BookingStatus;
cancellation_reason: string | null;
};
export type CreateAdminBookingData = {
client_name: string | null;
phone: string;
from_location: string;
to_location: string;
from_lat: number;
from_lng: number;
to_lat: number;
to_lng: number;
pickup_date: string;
pickup_time: string;
base_price: number;
days: number;
round_trip: boolean;
return_time: string | null;
week_days: App.Domains.Booking.Domain.Enums.WeekDays | null;
circulation_days: number[] | null;
special_requests: string | null;
awaiting_client: boolean;
};
export type CreatePublicBookingData = {
from_location: string;
to_location: string;
from_lat: number;
from_lng: number;
to_lat: number;
to_lng: number;
pickup_date: string;
pickup_time: string;
phone: string;
days: number;
round_trip: boolean;
return_time: string | null;
week_days: App.Domains.Booking.Domain.Enums.WeekDays | null;
circulation_days: number[] | null;
special_requests: string | null;
promo_code: string | null;
terms_accepted: boolean;
};
export type DriverDashboardData = {
total_trips: number;
rating: number;
confirmed_trips: number;
completed_trips: number;
cancelled_trips: number;
earnings_today: number;
total_earnings: number;
commission_today: number;
total_commission: number;
total_duration_minutes: number;
recent_available: Array<App.Domains.Booking.Application.Data.AvailableBookingData>;
recent_assigned: Array<App.Domains.Booking.Application.Data.AssignedBookingData>;
};
export type DriverRevenueData = {
id: string;
name: string | null;
earnings: number;
commission_due: number;
};
export type EnrollmentPersonData = {
position: number;
full_name: string;
age: number | null;
school_class: string | null;
health_notes: string | null;
profession: string | null;
};
export type EnrollmentPersonInputData = {
full_name: string | null;
age: number | null;
school_class: string | null;
health_notes: string | null;
profession: string | null;
};
export type PlaceSearchData = {
places: Array<App.Domains.Booking.Application.Data.PlaceSuggestionData>;
attribution: string;
};
export type PlaceSuggestionData = {
label: string;
detail: string | null;
lat: number;
lng: number;
source: "popular" | "osm";
};
export type PriceQuoteData = {
distance_km: number;
base_price: number;
go_price: number;
return_price: number | null;
trip_price: number;
days: number;
total_price: number;
surcharge_amount: number;
surcharge_free_window: string;
};
export type PricingSettingsData = {
base_price: number;
price_per_km: number;
time_surcharge: number;
surcharge_free_start_hour: number;
surcharge_free_end_hour: number;
};
export type PublicBookingCreatedData = {
booking_number: string;
status: App.Domains.Booking.Domain.Enums.BookingStatus;
status_label: string;
from_location: string;
to_location: string;
pickup_date: string;
pickup_time: string;
round_trip: boolean;
return_time: string | null;
is_recurring: boolean;
days: number;
total_price: number;
enrollment_url: string | null;
message: string;
};
export type PublicEnrollmentBookingData = {
booking_number: string;
from_location: string;
to_location: string;
pickup_date: string;
pickup_time: string;
round_trip: boolean;
return_time: string | null;
week_days: App.Domains.Booking.Domain.Enums.WeekDays | null;
circulation_days: number[] | null;
circulation_days_label: string | null;
days: number;
special_requests: string | null;
};
export type PublicEnrollmentData = {
booking: App.Domains.Booking.Application.Data.PublicEnrollmentBookingData;
phone: string | null;
};
export type SubmitEnrollmentData = {
client_name: string;
whatsapp: string;
email: string | null;
home_address: string;
kind: 'school' | 'work';
school_name: string | null;
school_contact: string | null;
workplace: string | null;
work_hours: string | null;
pickup_landmark: string | null;
dropoff_landmark: string | null;
people: Array<App.Domains.Booking.Application.Data.EnrollmentPersonInputData>;
id_document_type: 'cni' | 'passport' | 'other' | null;
id_document_other: string | null;
commitments: Record<string, boolean>;
};
export type TerminateSubscriptionData = {
cancellation_reason: string | null;
};
export type TransferSubscriptionData = {
driver_id: string;
};
export type TripPathData = {
coordinates: Array<[number, number]> | null;
};
export type TripPlaceData = {
name: string;
lat: number;
lng: number;
departures: number;
arrivals: number;
};
export type TripRouteData = {
from: string;
to: string;
count: number;
};
export type UpcomingSubscriptionDayData = {
date: string;
number: number;
is_makeup: boolean;
};
export type UpdateAdminBookingData = {
client_name: string | null;
phone: string;
from_location: string;
to_location: string;
from_lat: number;
from_lng: number;
to_lat: number;
to_lng: number;
pickup_date: string;
pickup_time: string;
base_price: number;
days: number;
round_trip: boolean;
return_time: string | null;
week_days: App.Domains.Booking.Domain.Enums.WeekDays | null;
circulation_days: number[] | null;
special_requests: string | null;
};
}
declare namespace App.Domains.Booking.Domain.Enums {
export type BookingKind = 'single' | 'subscription_parent' | 'subscription_child' | 'simple_return';
export type BookingStatus = 'pending' | 'confirmed' | 'in_progress' | 'completed' | 'cancelled' | 'expired' | 'missed' | 'awaiting_client';
export type TripType = 'go' | 'return';
export type WeekDays = 'lun_ven' | 'lun_sam' | 'lun_dim';
}
declare namespace App.Domains.Content.Application.Data {
export type AdminGlossaryData = {
terms: Array<App.Domains.Content.Application.Data.AdminGlossaryTermData>;
};
export type AdminGlossaryTermData = {
id: string;
term: string;
definition: string;
definition_html: string;
is_visible: boolean;
};
export type OwnerGlossaryTermData = {
id: string;
term: string;
definition_html: string;
};
}
declare namespace App.Domains.Finance.Application.Data {
export type AdminCommissionBookingData = {
id: string;
booking_number: string | null;
driver_earning: number;
};
export type AdminCommissionData = {
id: string;
status: App.Domains.Finance.Domain.Enums.CommissionStatus;
amount: number;
date: string | null;
driver: App.Domains.Fleet.Application.Data.AdminVehicleContractPartyData | null;
booking: App.Domains.Finance.Application.Data.AdminCommissionBookingData | null;
created_at: string;
updated_at: string;
};
export type AdminCommissionPageData = {
commissions: Array<App.Domains.Finance.Application.Data.AdminCommissionData>;
pagination: App.Shared.Data.PaginationData;
stats: App.Domains.Finance.Application.Data.AdminCommissionStatsData;
drivers: Array<App.Domains.Finance.Application.Data.AdminPaymentDriverOptionData>;
};
export type AdminCommissionStatsData = {
total_revenue: number;
total_count: number;
};
export type AdminDisbursementData = {
id: string;
paid_on: string;
amount: number;
method: App.Domains.Finance.Domain.Enums.DisbursementMethod;
method_label: string;
reference: string | null;
note: string | null;
has_proof: boolean;
status: 'recorded' | 'cancelled';
cancellation_reason: string | null;
cancelled_at: string | null;
created_by_name: string | null;
};
export type AdminDisbursementsData = {
disbursements: Array<App.Domains.Finance.Application.Data.AdminDisbursementData>;
summary: App.Domains.Finance.Application.Data.DisbursementSummaryData;
};
export type AdminDriverCommissionSituationData = {
due: number;
paid: number;
balance: number;
active_count: number;
driver_earning: number;
};
export type AdminDriverContractSituationData = {
vehicle_number: string | null;
start_date: string;
is_active: boolean;
validated_count: number;
validated_amount: number;
pending_count: number;
pending_amount: number;
late_count: number;
late_amount: number;
last_collected_on: string | null;
};
export type AdminDriverSituationData = {
commissions: App.Domains.Finance.Application.Data.AdminDriverCommissionSituationData;
contract: App.Domains.Finance.Application.Data.AdminDriverContractSituationData | null;
subscriptions: App.Domains.Finance.Application.Data.AdminDriverSubscriptionSituationData;
};
export type AdminDriverSubscriptionSituationData = {
count: number;
completed_bookings: number;
due: number;
paid: number;
balance: number;
unallocated_paid: number;
};
export type AdminFinanceDetailData = {
measure: App.Domains.Finance.Domain.Enums.FinanceMeasure;
from: string;
to: string;
views: Array<App.Domains.Finance.Application.Data.AdminFinanceViewData>;
remaining: number | null;
timeline: Array<App.Domains.Finance.Application.Data.FinancePointData>;
lines: Array<App.Domains.Finance.Application.Data.AdminFinanceLineData>;
};
export type AdminFinanceLineData = {
id: string | null;
name: string;
vehicles: Array<string>;
count: number | null;
amount: number;
due: number | null;
contract_id: string | null;
};
export type AdminFinanceMeasureData = {
key: App.Domains.Finance.Domain.Enums.FinanceMeasure;
total: number;
previous: number | null;
granularity: 'day' | 'week' | 'month';
points: Array<App.Domains.Finance.Application.Data.FinancePointData>;
};
export type AdminFinanceOverviewData = {
from: string;
to: string;
first_day: string;
measures: Array<App.Domains.Finance.Application.Data.AdminFinanceMeasureData>;
};
export type AdminFinanceViewData = {
key: 'pending' | 'generated' | 'simple' | 'subscription' | 'net';
total: number;
points: Array<App.Domains.Finance.Application.Data.FinancePointData>;
};
export type AdminPaymentData = {
id: string;
driver: App.Domains.Fleet.Application.Data.AdminVehicleContractPartyData | null;
driver_agent_id: string | null;
amount: number;
net_amount: number | null;
payment_type: App.Domains.Finance.Domain.Enums.PaymentType;
payment_method: 'cash' | 'bank_transfer' | 'check' | 'mobile_money' | 'other';
status: App.Domains.Finance.Domain.Enums.PaymentStatus;
payment_date: string | null;
is_agency: boolean;
reference_number: string | null;
notes: string | null;
contract_months: number | null;
driver_contract_id: string | null;
driver_contract_vehicle_number: string | null;
vehicle_contract_id: string | null;
vehicle_contract_vehicle_number: string | null;
is_editable: boolean;
can_validate: boolean;
can_cancel: boolean;
is_deletable: boolean;
created_at: string;
collected_on: string | null;
can_correct_collection_date: boolean;
};
export type AdminPaymentDetailData = {
payment: App.Domains.Finance.Application.Data.AdminPaymentData;
driver_situation: App.Domains.Finance.Application.Data.AdminDriverSituationData;
};
export type AdminPaymentDriverContractOptionData = {
id: string;
vehicle_number: string | null;
start_date: string;
end_date: string | null;
status: string;
end_reason: string | null;
is_active: boolean;
};
export type AdminPaymentDriverOptionData = {
id: string;
name: string | null;
agent_id: string | null;
contract_months: number | null;
vehicle_number: string | null;
contracts: Array<App.Domains.Finance.Application.Data.AdminPaymentDriverContractOptionData>;
};
export type AdminPaymentPageData = {
payments: Array<App.Domains.Finance.Application.Data.AdminPaymentData>;
pagination: App.Shared.Data.PaginationData;
stats: App.Domains.Finance.Application.Data.AdminPaymentStatsData | null;
drivers: Array<App.Domains.Finance.Application.Data.AdminPaymentDriverOptionData>;
counts: { [key: string]: number };
total: App.Shared.Data.ListTotalData;
days: Array<App.Shared.Data.ListDayData>;
};
export type AdminPaymentStatsData = {
total_paid: number;
total_due: number;
balance_due: number;
paid_this_month: number;
validated_payments_amount: number;
validated_payments_count: number;
pending_payments_amount: number;
pending_payments_count: number;
cancelled_payments_amount: number;
cancelled_payments_count: number;
};
export type AdminPaymentSubscriptionOptionData = {
subscription_booking_id: string;
booking_number: string;
client_name: string | null;
balance_due: number;
};
export type AdminRemunerationStatementListItemData = {
id: string;
number: string | null;
status: App.Domains.Finance.Domain.Enums.RemunerationStatementStatus;
status_label: string;
month: string;
owner_name: string;
vehicle_number: string;
owner_id: string | null;
vehicle_id: string | null;
vehicle_contract_id: string;
balance_due: number;
anomaly_count: number;
};
export type AdminRemunerationStatementPageData = {
statements: Array<App.Domains.Finance.Application.Data.AdminRemunerationStatementListItemData>;
pagination: App.Shared.Data.PaginationData;
};
export type CancelPaymentsBatchData = {
payment_ids: Array<string>;
reason: string;
notify_drivers: boolean;
pending_ids: Array<string>;
};
export type CancelRemunerationStatementData = {
reason: string;
};
export type ContractPaymentGenerationData = {
created: number;
total_net: number;
skipped: Array<string>;
};
export type ContractPaymentPeriodData = {
from: string;
to: string;
};
export type ContractPaymentPreviewData = {
from: string;
to: string;
daily_amount: number;
daily_tax: number;
daily_net_amount: number;
total_net: number;
counts: { [key: string]: number };
days: Array<App.Domains.Finance.Application.Data.PlannedDayData>;
};
export type CorrectCollectionDateData = {
collected_on: string;
};
export type CreatePaymentData = {
driver_id: string;
payment_type: 'commission' | 'contract' | 'subscription_revenue';
amount: number;
payment_method: 'cash' | 'bank_transfer' | 'check' | 'mobile_money' | 'other';
payment_date: string;
notes: string | null;
reference_number: string | null;
driver_contract_id: string | null;
subscription_booking_id: string | null;
};
export type DisbursableContractData = {
id: string;
owner_name: string | null;
vehicle_number: string | null;
status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus;
outstanding: number;
};
export type DisbursableContractsData = {
contracts: Array<App.Domains.Finance.Application.Data.DisbursableContractData>;
};
export type DisbursementSummaryData = {
net_earned: number;
disbursed: number;
outstanding: number;
};
export type DriverFinanceData = {
unique_booking_earnings: number;
commission_due: number;
commission_paid: number;
commission_balance: number;
subscription_due: number;
subscription_paid: number;
subscription_balance: number;
unallocated_subscription_paid: number;
subscriptions: Array<App.Domains.Finance.Application.Data.DriverSubscriptionFinanceData>;
payment_history: App.Domains.Finance.Application.Data.DriverPaymentHistoryPageData;
};
export type DriverPaymentHistoryData = {
id: string;
payment_type: 'commission' | 'subscription_revenue';
amount: number;
payment_date: string;
payment_method: string;
subscription_booking_number: string | null;
reference_number: string | null;
};
export type DriverPaymentHistoryPageData = {
data: Array<App.Domains.Finance.Application.Data.DriverPaymentHistoryData>;
current_page: number;
last_page: number;
per_page: number;
total: number;
};
export type DriverSubscriptionFinanceData = {
subscription_id: string;
booking_number: string;
bookings_count: number;
amount: number;
paid: number;
balance_due: number;
};
export type FinancePointData = {
start: string;
end: string;
amount: number;
};
export type GenerateContractPaymentsData = {
from: string;
to: string;
regenerate_cancelled: Array<string>;
expected: Array<string>;
};
export type GenerateRemunerationStatementsData = {
month: string;
vehicle_contract_id: string | null;
};
export type MonthlyPayoutData = {
month: string;
is_current: boolean;
is_worked: boolean;
status: "current" | "review_pending" | "validated" | "before_statements";
business_days: number;
counted_days: number;
agent_leave_days: number;
immobilization_days: number;
pending_count: number;
pending_amount: number;
revenue: number | null;
recovered: number | null;
total_revenue: number | null;
recovered_count: number | null;
unpaid_days: number | null;
charges_deducted: number | null;
balance_due: number | null;
is_estimate: boolean;
statement_id: string | null;
statement_number: string | null;
has_pdf: boolean;
worked_months_to_date: number;
pdf_state: 'ready' | 'preparing' | 'expired' | null;
downloads_left: number | null;
sent_by_email: boolean | null;
repair_deducted: number | null;
};
export type OwnerDisbursementData = {
id: string;
paid_on: string;
amount: number;
has_proof: boolean;
};
export type OwnerDisbursementsData = {
summary: App.Domains.Finance.Application.Data.DisbursementSummaryData | null;
disbursements: Array<App.Domains.Finance.Application.Data.OwnerDisbursementData> | null;
};
export type OwnerEarningsActivityData = {
counted_days: number;
agent_leave_days: number;
immobilization_days: number;
};
export type OwnerEarningsData = {
from: string;
to: string;
statements_visible: boolean;
first_start: string | null;
vehicles: Array<App.Domains.Finance.Application.Data.OwnerEarningsVehicleData>;
months: Array<App.Domains.Finance.Application.Data.OwnerEarningsMonthData>;
totals: App.Domains.Finance.Application.Data.OwnerEarningsTotalsData;
activity: App.Domains.Finance.Application.Data.OwnerEarningsActivityData;
};
export type OwnerEarningsMonthData = {
month: string;
lead: boolean;
collected: Array<number>;
net: Array<number | null> | null;
net_estimate: boolean;
disbursed: Array<number> | null;
};
export type OwnerEarningsTotalsData = {
collected: number;
collected_previous: number | null;
pending_count: number;
pending_amount: number;
charges_deducted: number | null;
net_validated: number | null;
net_estimate: number | null;
disbursed: number | null;
outstanding: number | null;
};
export type OwnerEarningsVehicleData = {
id: string;
vehicle_number: string;
collected: number;
net_validated: number | null;
net_estimate: number | null;
disbursed: number | null;
outstanding: number | null;
};
export type OwnerPaymentListItemData = {
id: string;
payment_date: string;
net_amount: number;
status: 'completed' | 'pending';
};
export type OwnerPaymentListPageData = {
payments: Array<App.Domains.Finance.Application.Data.OwnerPaymentListItemData>;
totals: App.Domains.Finance.Application.Data.OwnerPaymentTotalsData;
pagination: App.Shared.Data.PaginationData;
};
export type OwnerPaymentTotalsData = {
paid: number;
pending: number;
};
export type OwnerStatementData = {
id: string;
number: string;
month: string;
balance_due: number;
has_pdf: boolean;
pdf_state: 'ready' | 'preparing' | 'expired';
downloads_left: number;
sent_by_email: boolean;
};
export type PaymentsCancelledData = {
cancelled: number;
};
export type PaymentsValidatedData = {
validated: number;
};
export type PlannedDayData = {
date: string;
class: 'out_of_contract' | 'weekend' | 'agent_pause' | 'immobilized' | 'paid' | 'cancelled' | 'to_generate';
payment_id: string | null;
};
export type PurgeCancelledPaymentsData = {
payment_ids: Array<string> | null;
};
export type PurgedData = {
deleted: number;
};
export type RemunerationStatementDetailData = {
id: string;
number: string | null;
status: App.Domains.Finance.Domain.Enums.RemunerationStatementStatus;
status_label: string;
month: string;
note: string | null;
is_first_statement: boolean;
can_validate: boolean;
blocking: Array<string>;
figures: App.Domains.Finance.Application.Data.StatementFiguresData;
opening: App.Domains.Finance.Application.Data.RemunerationStatementOpeningData;
repair_opened: number | null;
repair_deducted: number | null;
validated_at: string | null;
validated_by_name: string | null;
sent_at: string | null;
cancelled_at: string | null;
cancel_reason: string | null;
replaces_id: string | null;
replaced_by_id: string | null;
has_pdf: boolean;
issued_on: string | null;
delivery: 'email' | 'none';
pdf_state: 'ready' | 'preparing' | 'expired';
owner_download_count: number;
owner_email: string | null;
owner_id: string | null;
siblings: Array<App.Domains.Finance.Application.Data.RemunerationStatementSiblingData>;
};
export type RemunerationStatementOpeningData = {
internet: number;
spotify: number;
manager: number;
};
export type RemunerationStatementSiblingData = {
id: string;
month: string;
number: string | null;
status: App.Domains.Finance.Domain.Enums.RemunerationStatementStatus;
status_label: string;
};
export type StatementFiguresData = {
month: string;
owner_name: string;
vehicle_number: string;
contract_months: number;
start_date: string;
business_days: number;
pause_days: number;
immobilization_days: number;
counted_days: number;
daily_amount: number;
revenue: number;
recovered: number;
pending_count: number;
pending_amount: number;
charges: Array<{ key: "internet" | "spotify" | "manager"; label: string; due: number; month_due?: number; outstanding: number; ceiling?: number; proposed: number; deducted: number }>;
deducted_total: number;
balance_due: number;
revenue_within_target: number;
revenue_beyond_target: number;
agency_share: number;
cumulative_revenue: number;
cumulative_charges: number;
cumulative_net: number;
worked_months: number;
pause_days_taken: number;
pause_allowance: number;
is_first_statement: boolean;
anomalies: Array<string>;
calendar_days: number;
recovered_count: number;
total_revenue: number;
received_amount: number;
gap: number;
gap_causes: Array<string>;
legacy_layout: boolean;
repair_outstanding: number;
repair_opened: number;
repair_proposed: number;
repair_deducted: number;
repair_remaining: number;
target_remaining: number;
};
export type StatementsGeneratedData = {
created: number;
};
export type UpdatePaymentData = {
amount: number;
payment_method: 'cash' | 'bank_transfer' | 'check' | 'mobile_money' | 'other';
payment_date: string;
notes: string | null;
reference_number: string | null;
};
export type UpdateRemunerationStatementData = {
deducted_internet: number | null;
deducted_spotify: number | null;
deducted_manager: number | null;
opening_internet: number | null;
opening_spotify: number | null;
opening_manager: number | null;
note: string | null;
repair_opened: number | null;
repair_deducted: number | null;
issued_on?: string | null;
};
export type ValidatePaymentData = {
collected_on: string | null;
};
export type ValidatePaymentsBatchData = {
payment_ids: Array<string>;
collected_on: string;
notify_drivers: boolean;
};
export type ValidateRemunerationStatementData = {
issued_on: string | null;
send: boolean;
};
}
declare namespace App.Domains.Finance.Domain.Enums {
export type CommissionStatus = 'active' | 'cancelled';
export type DisbursementMethod = 'mobile_money' | 'bank_transfer';
export type FinanceMeasure = 'contract_payments' | 'commissions' | 'rides' | 'disbursements';
export type PaymentStatus = 'pending' | 'completed' | 'cancelled' | 'failed';
export type PaymentType = 'commission' | 'contract' | 'bonus' | 'other' | 'subscription_revenue';
export type RemunerationStatementStatus = 'draft' | 'validated' | 'cancelled';
}
declare namespace App.Domains.Fleet.Application.Data {
export type ActivePauseData = {
start_date: string;
reason_type: App.Domains.Fleet.Domain.Enums.VehiclePauseReason;
reason_label: string;
reason_notes: string | null;
is_auto: boolean;
};
export type AdminAvailableVehicleData = {
id: string;
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
owner_id: string | null;
owner_name: string | null;
};
export type AdminDashboardPreparationData = {
done: number;
total: number;
};
export type AdminDashboardVehicleContractData = {
id: string | null;
months: number;
worked_months: number;
settled: boolean;
};
export type AdminDashboardVehicleData = {
id: string;
vehicle_number: string;
state: 'active' | 'paused' | 'immobilized' | 'pending' | 'none';
driver: App.Shared.Data.NamedLinkData | null;
driver_since: string | null;
driver_planned: boolean;
internal: boolean;
owner: App.Shared.Data.NamedLinkData | null;
days: Array<App.Domains.Fleet.Application.Data.AdminDashboardVehicleDayData> | null;
pending_amount: number | null;
stopped_days: number | null;
contract: App.Domains.Fleet.Application.Data.AdminDashboardVehicleContractData | null;
preparation: App.Domains.Fleet.Application.Data.AdminDashboardPreparationData | null;
};
export type AdminDashboardVehicleDayData = {
date: string;
state: 'paid' | 'pending' | 'cancelled' | 'paused' | 'immobilized' | 'not_started' | 'missing';
};
export type AdminInternalAssignmentData = {
id: string;
driver_id: string;
driver_name: string | null;
vehicle_number: string | null;
start_date: string;
end_date: string | null;
notes: string | null;
ended_reason: "manual" | "driver_contract" | null;
};
export type AdminOwnerDetailData = {
id: string;
name: string;
email: string | null;
phone: string;
adresse: string | null;
is_active: boolean;
vehicles: Array<App.Domains.Fleet.Application.Data.AdminOwnerVehicleData>;
created_at: string;
};
export type AdminOwnerDossierContractData = {
id: string;
status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus;
contract_months: number;
start_date: string | null;
end_date: string | null;
planned_end_date: string | null;
total_amount: number;
total_paid: number;
progress_percent: number;
pauses: App.Domains.Fleet.Application.Data.OwnerContractPauseSummaryData | null;
};
export type AdminOwnerDossierData = {
id: string;
name: string;
email: string | null;
phone: string;
adresse: string | null;
is_active: boolean;
created_at: string;
last_login_at: string | null;
totals: App.Domains.Fleet.Application.Data.AdminOwnerDossierTotalsData;
vehicles: Array<App.Domains.Fleet.Application.Data.AdminOwnerDossierVehicleData>;
statements: Array<App.Domains.Fleet.Application.Data.AdminOwnerDossierStatementData> | null;
disbursements: Array<App.Domains.Fleet.Application.Data.AdminOwnerDossierDisbursementData> | null;
payments: Array<App.Domains.Fleet.Application.Data.AdminOwnerDossierPaymentData> | null;
activity: Array<App.Domains.Audit.Application.Data.ActivityEntryData> | null;
};
export type AdminOwnerDossierDisbursementData = {
disbursement: App.Domains.Finance.Application.Data.AdminDisbursementData;
vehicle_contract_id: string;
vehicle_number: string | null;
};
export type AdminOwnerDossierPastContractData = {
id: string;
status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus;
end_date: string | null;
};
export type AdminOwnerDossierPaymentData = {
id: string;
payment_date: string | null;
vehicle_number: string | null;
driver: App.Domains.Fleet.Application.Data.AdminVehicleContractPartyData | null;
amount: number;
status: App.Domains.Finance.Domain.Enums.PaymentStatus;
};
export type AdminOwnerDossierStatementData = {
id: string;
number: string | null;
month: string;
vehicle_number: string;
balance_due: number | null;
status: App.Domains.Finance.Domain.Enums.RemunerationStatementStatus;
status_label: string;
};
export type AdminOwnerDossierTotalsData = {
disbursed: number | null;
remaining: number;
outstanding: number | null;
vehicles_in_service: number;
vehicles_total: number;
};
export type AdminOwnerDossierVehicleData = {
id: string;
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
state: 'active' | 'paused' | 'immobilized' | 'pending' | 'completed' | 'no_contract' | 'inactive';
pause_since: string | null;
pause_reason_label: string | null;
driver: App.Domains.Fleet.Application.Data.AdminVehiclePersonData | null;
contract: App.Domains.Fleet.Application.Data.AdminOwnerDossierContractData | null;
past_contracts: Array<App.Domains.Fleet.Application.Data.AdminOwnerDossierPastContractData>;
};
export type AdminOwnerListItemData = {
id: string;
name: string;
email: string | null;
phone: string;
adresse: string | null;
is_active: boolean;
vehicles: Array<App.Domains.Fleet.Application.Data.AdminOwnerVehicleBadgeData>;
created_at: string;
};
export type AdminOwnerPageData = {
owners: Array<App.Domains.Fleet.Application.Data.AdminOwnerListItemData>;
pagination: App.Shared.Data.PaginationData;
stats: App.Domains.Fleet.Application.Data.AdminOwnerStatsData;
};
export type AdminOwnerStatsData = {
total: number;
active: number;
inactive: number;
};
export type AdminOwnerVehicleBadgeData = {
id: string;
vehicle_number: string;
};
export type AdminOwnerVehicleContractData = {
id: string;
contract_months: number;
total_amount: number;
total_paid: number;
start_date: string | null;
end_date: string | null;
unlimited_internet: number;
spotify_premium: number;
manager_remuneration: number;
invested_amount: number | null;
notes: string | null;
};
export type AdminOwnerVehicleData = {
id: string;
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
notes: string | null;
is_active: boolean;
has_driver: boolean;
driver_name: string | null;
contract: App.Domains.Fleet.Application.Data.AdminOwnerVehicleContractData | null;
};
export type AdminPreparationData = {
preparation_steps: Array<App.Domains.Fleet.Application.Data.AdminPreparationStepData>;
preparation_editable: boolean;
};
export type AdminPreparationStepData = {
id: string;
label: string;
position: number;
is_agent_arrival: boolean;
done_on: string | null;
done_by_name: string | null;
has_proof: boolean;
proof_original_name: string | null;
planned_on: string | null;
};
export type AdminVehicleActiveContractData = {
id: string;
status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus;
total_amount: number;
monthly_payment: number;
total_paid: number;
remaining_amount: number;
surplus: number;
progress_percentage: number;
start_date: string | null;
end_date: string | null;
recent_payments: Array<App.Domains.Fleet.Application.Data.AdminVehiclePaymentData>;
payments_count: number;
};
export type AdminVehicleContractDetailData = {
contract: App.Domains.Fleet.Application.Data.AdminVehicleContractListItemData;
progress: App.Domains.Fleet.Application.Data.AdminVehicleContractTargetsData;
payments_count: number;
payments_by_month: Array<App.Domains.Fleet.Application.Data.AdminVehicleContractMonthData>;
driver_contracts: Array<App.Domains.Fleet.Application.Data.AdminVehicleContractDriverData>;
pauses: Array<App.Domains.Fleet.Application.Data.VehiclePauseData>;
current_driver: App.Domains.Fleet.Application.Data.AdminVehicleContractPartyData | null;
current_driver_since: string | null;
current_internal_assignment: App.Domains.Fleet.Application.Data.AdminInternalAssignmentData | null;
internal_assignments: Array<App.Domains.Fleet.Application.Data.AdminInternalAssignmentData>;
preparation_steps: Array<App.Domains.Fleet.Application.Data.AdminPreparationStepData>;
preparation_editable: boolean;
disbursement_summary: App.Domains.Finance.Application.Data.DisbursementSummaryData;
};
export type AdminVehicleContractDriverData = {
id: string;
driver_id: string | null;
driver_name: string | null;
start_date: string | null;
end_date: string | null;
contract_months: number;
status: App.Domains.Workforce.Domain.Enums.DriverContractStatus;
payments_count: number;
end_reason: string | null;
};
export type AdminVehicleContractListItemData = {
id: string;
status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus;
owner: App.Domains.Fleet.Application.Data.AdminVehicleContractPartyData | null;
vehicle: App.Domains.Fleet.Application.Data.AdminVehicleContractVehicleData | null;
contract_months: number | null;
start_date: string | null;
end_date: string | null;
total_amount: number;
total_paid: number;
remaining: number;
surplus: number;
progress_percent: number;
unlimited_internet: number | null;
spotify_premium: number | null;
manager_remuneration: number | null;
invested_amount: number | null;
notes: string | null;
is_editable: boolean;
is_deletable: boolean;
ready_to_settle: boolean;
revenue_percent: number;
charges_percent: number;
created_at: string;
};
export type AdminVehicleContractMonthData = {
month: string;
total: number;
};
export type AdminVehicleContractPageData = {
contracts: Array<App.Domains.Fleet.Application.Data.AdminVehicleContractListItemData>;
pagination: App.Shared.Data.PaginationData;
available_vehicles: Array<App.Domains.Fleet.Application.Data.AdminAvailableVehicleData>;
};
export type AdminVehicleContractPartyData = {
id: string;
name: string | null;
phone: string | null;
email: string | null;
};
export type AdminVehicleContractProgressData = {
id: string;
total_paid: number;
total_amount: number;
progress_percentage: number;
};
export type AdminVehicleContractTargetsData = {
revenue_cumulative: number;
revenue_target: number;
charges_cumulative: number;
charges_target: number;
worked_months: number;
contract_months: number;
last_statement_month: string | null;
revenue_reached_month: string | null;
charges_reached_month: string | null;
};
export type AdminVehicleContractVehicleData = {
id: string;
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
is_active: boolean;
notes: string | null;
};
export type AdminVehicleCurrentDriverData = {
driver_id: string;
name: string | null;
phone: string | null;
start_date: string | null;
contract_months: number;
accrued_leave_days: number;
used_leave_days: number;
};
export type AdminVehicleDetailData = {
id: string;
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
notes: string | null;
is_active: boolean;
active_pause: App.Domains.Fleet.Application.Data.VehiclePauseData | null;
contract: App.Domains.Fleet.Application.Data.AdminVehicleActiveContractData | null;
past_contracts: Array<App.Domains.Fleet.Application.Data.AdminVehiclePastContractData>;
driver_history: Array<App.Domains.Fleet.Application.Data.AdminVehicleDriverContractData>;
owner: App.Domains.Fleet.Application.Data.AdminVehicleOwnerData | null;
current_driver: App.Domains.Fleet.Application.Data.AdminVehicleCurrentDriverData | null;
pauses: Array<App.Domains.Fleet.Application.Data.VehiclePauseData>;
current_internal_assignment: App.Domains.Fleet.Application.Data.AdminInternalAssignmentData | null;
};
export type AdminVehicleDriverContractData = {
id: string;
driver_id: string | null;
driver_name: string | null;
start_date: string | null;
end_date: string | null;
contract_months: number;
is_active: boolean;
end_reason: string | null;
};
export type AdminVehicleListItemData = {
id: string;
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
notes: string | null;
is_active: boolean;
is_on_pause: boolean;
is_immobilized: boolean;
active_pause_id: string | null;
owner: App.Domains.Fleet.Application.Data.AdminVehiclePersonData | null;
driver: App.Domains.Fleet.Application.Data.AdminVehiclePersonData | null;
contract: App.Domains.Fleet.Application.Data.AdminVehicleContractProgressData | null;
created_at: string;
};
export type AdminVehicleOwnerData = {
id: string;
name: string;
phone: string | null;
email: string | null;
};
export type AdminVehiclePageData = {
vehicles: Array<App.Domains.Fleet.Application.Data.AdminVehicleListItemData>;
pagination: App.Shared.Data.PaginationData;
stats: App.Domains.Fleet.Application.Data.AdminVehicleStatsData;
owners: Array<App.Domains.Fleet.Application.Data.AdminVehiclePersonData>;
};
export type AdminVehiclePastContractData = {
id: string;
total_amount: number;
total_paid: number;
start_date: string | null;
end_date: string | null;
status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus;
};
export type AdminVehiclePaymentData = {
id: string;
amount: number;
payment_date: string | null;
payment_method: string | null;
reference_number: string | null;
};
export type AdminVehiclePersonData = {
id: string;
name: string | null;
phone: string | null;
};
export type AdminVehicleStatsData = {
total: number;
active: number;
paused: number;
immobilized: number;
without_contract: number;
};
export type AssignInternalDriverData = {
driver_id: string;
start_date: string;
notes: string | null;
};
export type ContractDurationData = {
months: number;
total_amount: number;
invested_amount: number | null;
};
export type CreateOwnerData = {
name: string;
email: string | null;
phone: string;
password: string;
adresse: string | null;
is_active: boolean;
vehicle: App.Domains.Fleet.Application.Data.OwnerVehicleAttachmentData | null;
confirm_transfer: boolean;
};
export type CreateVehicleContractData = {
vehicle_id: string;
contract_months: number;
total_amount: number;
start_date: string | null;
unlimited_internet: number | null;
spotify_premium: number | null;
manager_remuneration: number | null;
notes: string | null;
invested_amount: number | null;
pending: boolean;
};
export type EndInternalAssignmentData = {
end_date: string;
};
export type InternalAssignmentCandidateData = {
id: string;
name: string | null;
phone: string | null;
};
export type OwnerContractDetailData = {
contract_months: number;
start_date: string;
total_amount: number;
total_paid: number;
remaining_amount: number;
daily_net_amount: number;
progress_percentage: number;
months_elapsed: number;
total_charges: number;
unlimited_internet: number;
spotify_premium: number;
manager_remuneration: number;
total_days: number;
invested_amount: number | null;
pauses: App.Domains.Fleet.Application.Data.OwnerContractPauseSummaryData;
latest_statement: App.Domains.Finance.Application.Data.StatementFiguresData | null;
};
export type OwnerContractPauseSummaryData = {
pause_allowance: number;
pause_days_taken: number;
pause_days_available: number;
pause_days_remaining: number;
pause_overrun: number;
};
export type OwnerContractSummaryData = {
contract_months: number;
months_elapsed: number;
progress_percentage: number;
remaining_amount: number;
paid_amount: number;
pending_amount: number;
charges_deducted: number | null;
revenue_progress: number;
pauses: App.Domains.Fleet.Application.Data.OwnerContractPauseSummaryData;
};
export type OwnerPreparationStepData = {
id: string;
label: string;
done_on: string | null;
has_proof: boolean;
is_agent_arrival: boolean;
planned_on: string | null;
};
export type OwnerVehicleAttachmentData = {
mode: 'existing' | 'new';
vehicle_id: string | null;
vehicle_number: string | null;
vehicle_type: 'moto' | 'tricycle' | 'car' | null;
notes: string | null;
contract: App.Domains.Fleet.Application.Data.VehicleContractInputData | null;
};
export type OwnerVehicleDetailData = {
id: string;
vehicle_number: string;
vehicle_type: string | null;
state: "active" | "paused" | "immobilized" | "pending" | "completed";
active_pause: App.Domains.Fleet.Application.Data.ActivePauseData | null;
contract: App.Domains.Fleet.Application.Data.OwnerContractDetailData | null;
preparation_steps: Array<App.Domains.Fleet.Application.Data.OwnerPreparationStepData> | null;
};
export type OwnerVehicleEditData = {
id: string;
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
notes: string | null;
contract: App.Domains.Fleet.Application.Data.VehicleContractInputData | null;
};
export type OwnerVehiclePausesData = {
summary: App.Domains.Fleet.Application.Data.OwnerContractPauseSummaryData | null;
items: Array<App.Domains.Fleet.Application.Data.VehiclePauseData>;
};
export type OwnerVehicleSummaryData = {
id: string;
vehicle_number: string;
vehicle_type: string | null;
state: "active" | "paused" | "immobilized" | "pending" | "completed";
pause_reason_label: string | null;
contract: App.Domains.Fleet.Application.Data.OwnerContractSummaryData | null;
preparation_done: number | null;
preparation_total: number | null;
};
export type PreparationStepSettingsData = {
steps: Array<App.Domains.Fleet.Application.Data.PreparationStepTemplateData>;
};
export type PreparationStepTemplateData = {
id: string;
label: string;
};
export type SaveVehicleData = {
vehicle_number: string;
vehicle_type: 'moto' | 'tricycle' | 'car';
notes: string | null;
};
export type SetOwnerStatusData = {
is_active: boolean;
};
export type UpdateInvestedAmountData = {
invested_amount: number;
};
export type UpdateOwnerData = {
name: string;
email: string | null;
phone: string;
adresse: string | null;
is_active: boolean | null;
vehicles: Array<App.Domains.Fleet.Application.Data.OwnerVehicleEditData>;
add_vehicle: App.Domains.Fleet.Application.Data.OwnerVehicleAttachmentData | null;
confirm_transfer: boolean;
};
export type UpdateOwnerPasswordData = {
password: string;
};
export type UpdatePreparationStepSettingsData = {
steps: Array<{ id: string | null; label: string }>;
};
export type UpdateVehicleContractData = {
contract_months: number;
total_amount: number;
status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus;
start_date: string | null;
vehicle_id: string | null;
unlimited_internet: number | null;
spotify_premium: number | null;
manager_remuneration: number | null;
notes: string | null;
invested_amount: number | null;
};
export type UpdateVehicleContractSettingsData = {
terms: Array<{ months: number; total_amount: number; daily_amount: number; daily_tax: number; invested_amount?: number | null }>;
unlimited_internet: number;
spotify_premium: number;
manager_remuneration: number;
};
export type VehicleContractDefaultsData = {
durations: Array<App.Domains.Fleet.Application.Data.ContractDurationData>;
unlimited_internet: number;
spotify_premium: number;
manager_remuneration: number;
};
export type VehicleContractInputData = {
contract_months: number;
total_amount: number;
start_date: string;
unlimited_internet: number | null;
spotify_premium: number | null;
manager_remuneration: number | null;
notes: string | null;
invested_amount: number | null;
};
export type VehicleContractSettingsData = {
terms: Array<App.Domains.Fleet.Application.Data.VehicleContractTermData>;
unlimited_internet: number;
spotify_premium: number;
manager_remuneration: number;
};
export type VehicleContractTermData = {
months: number;
total_amount: number;
daily_amount: number;
daily_tax: number;
invested_amount: number | null;
};
export type VehiclePauseData = {
id: string;
start_date: string;
end_date: string | null;
reason_type: App.Domains.Fleet.Domain.Enums.VehiclePauseReason;
reason_label: string;
reason_notes: string | null;
is_auto: boolean;
days_count: number | null;
};
}
declare namespace App.Domains.Fleet.Domain.Enums {
export type VehicleContractStatus = 'pending' | 'active' | 'completed' | 'cancelled';
export type VehiclePauseReason = 'agent_leave' | 'agent_change' | 'technical' | 'accident' | 'legal' | 'other';
}
declare namespace App.Domains.Identity.Application.Data {
export type AdminPermissionCatalogData = {
groups: Array<App.Domains.Identity.Application.Data.AdminPermissionGroupData>;
};
export type AdminPermissionData = {
name: string;
label: string;
description: string | null;
family: string;
roles: Array<App.Domains.Identity.Application.Data.AdminUserRoleData>;
};
export type AdminPermissionGroupData = {
label: string;
permissions: Array<App.Domains.Identity.Application.Data.AdminPermissionData>;
};
export type AdminRoleDetailData = {
id: number;
name: string;
label: string;
description: string | null;
is_reference: boolean;
permissions: Array<App.Domains.Identity.Application.Data.AdminPermissionData>;
users: Array<App.Domains.Identity.Application.Data.AdminRoleUserData>;
};
export type AdminRoleFormData = {
label: string;
description: string | null;
permissions: Array<string>;
};
export type AdminRoleListItemData = {
id: number;
name: string;
label: string;
description: string | null;
is_reference: boolean;
permissions_count: number;
users_count: number;
};
export type AdminRolePageData = {
roles: Array<App.Domains.Identity.Application.Data.AdminRoleListItemData>;
};
export type AdminRoleUserData = {
id: string;
name: string;
email: string | null;
profil: App.Domains.Identity.Domain.Enums.Profil;
};
export type AdminUserFormData = {
name: string;
email: string | null;
phone: string;
role: string;
adresse: string | null;
is_active: boolean;
password: string | null;
};
export type AdminUserListItemData = {
id: string;
name: string;
email: string | null;
phone: string;
adresse: string | null;
is_active: boolean;
roles: Array<App.Domains.Identity.Application.Data.AdminUserRoleData>;
created_at: string;
};
export type AdminUserPageData = {
users: Array<App.Domains.Identity.Application.Data.AdminUserListItemData>;
pagination: App.Shared.Data.PaginationData;
stats: App.Domains.Identity.Application.Data.AdminUserStatsData;
assignable_roles: Array<App.Domains.Identity.Application.Data.AdminUserRoleData>;
};
export type AdminUserRoleData = {
name: string;
label: string;
};
export type AdminUserStatsData = {
total: number;
active: number;
inactive: number;
};
export type ChangePasswordData = {
current_password: string;
password: string;
};
export type DeviceSessionData = {
id: number;
user_agent: string | null;
ip_address: string | null;
created_at: string;
last_used_at: string | null;
is_current: boolean;
};
export type ForgotPasswordData = {
email: string;
};
export type LoginData = {
email: string;
password: string;
profil: App.Domains.Identity.Domain.Enums.Profil | null;
};
export type LoginResponseData = {
token: string;
user: App.Domains.Identity.Application.Data.UserData;
};
export type ResetPasswordData = {
token: string;
password: string;
};
export type SetAdminUserStatusData = {
is_active: boolean;
};
export type UpdateAdminUserPasswordData = {
password: string;
};
export type UpdateProfileData = {
name: string;
phone: string;
adresse: string | null;
};
export type UserData = {
id: string;
name: string | null;
email: string | null;
phone: string | null;
adresse: string | null;
profil: App.Domains.Identity.Domain.Enums.Profil;
dashboard_path: string;
roles: Array<string>;
permissions: Array<string>;
};
}
declare namespace App.Domains.Identity.Domain.Enums {
export type Profil = 'admin' | 'client' | 'driver' | 'owner';
}
declare namespace App.Domains.Notification.Application.Data {
export type DeletedNotificationsData = {
deleted: number;
};
export type DeviceTokenData = {
token: string;
};
export type NotificationData = {
id: number;
title: string;
message: string;
type: 'info' | 'success' | 'warning' | 'error';
is_read: boolean;
data: Record<string, unknown> | null;
created_at: string;
};
export type NotificationPageData = {
data: Array<App.Domains.Notification.Application.Data.NotificationData>;
unread_count: number;
current_page: number;
last_page: number;
per_page: number;
total: number;
};
export type NotificationPreferencesData = {
push_notifications: boolean;
email_notifications: boolean;
};
export type UpdatePreferencesData = {
push_notifications?: boolean;
email_notifications?: boolean;
};
}
declare namespace App.Domains.Workforce.Application.Data {
export type AdminDashboardDriverData = {
id: string;
name: string;
vehicle: App.Shared.Data.NamedLinkData | null;
under_contract: boolean;
internal: boolean;
state: 'on_trip' | 'paused' | 'available' | 'planned' | 'none';
rides: number | null;
rides_amount: number | null;
commissions_paid: number | null;
commissions_due: number | null;
pending_payments: number | null;
};
export type AdminDashboardDriversData = {
from: string;
to: string;
drivers: Array<App.Domains.Workforce.Application.Data.AdminDashboardDriverData>;
};
export type AdminDriverActiveContractData = {
id: string;
vehicle_id: string;
vehicle_number: string;
vehicle_type: string | null;
vehicle_color: string | null;
owner_id: string | null;
owner_name: string | null;
owner_phone: string | null;
contract_months: number;
start_date: string;
months_elapsed: number;
editable: boolean;
is_provisional: boolean;
};
export type AdminDriverBookingStatsData = {
total: number;
completed: number;
cancelled: number;
confirmed: number;
in_progress: number;
total_minutes: number;
average_rating: number;
};
export type AdminDriverCommissionStatsData = {
driver_earning: number;
unpaid_revenue: number;
paid_revenue: number;
};
export type AdminDriverContractDetailData = {
contract: App.Domains.Workforce.Application.Data.AdminDriverContractListItemData;
payments_count: number;
total_paid: number;
payments_by_month: Array<App.Domains.Fleet.Application.Data.AdminVehicleContractMonthData>;
pauses: Array<App.Domains.Fleet.Application.Data.VehiclePauseData>;
vehicle_color: string | null;
owner: App.Domains.Fleet.Application.Data.AdminVehicleContractPartyData | null;
vehicle_contract_id: string | null;
vehicle_contract_status: App.Domains.Fleet.Domain.Enums.VehicleContractStatus | null;
vehicle_contract_months: number | null;
vehicle_contract_notes: string | null;
is_reopenable: boolean;
days_to_generate: number;
};
export type AdminDriverContractListItemData = {
id: string;
status: App.Domains.Workforce.Domain.Enums.DriverContractStatus;
driver: App.Domains.Fleet.Application.Data.AdminVehicleContractPartyData | null;
driver_is_active: boolean;
vehicle: App.Domains.Fleet.Application.Data.AdminVehicleContractVehicleData | null;
start_date: string | null;
is_provisional: boolean;
end_date: string | null;
contract_months: number;
months_elapsed: number;
accrued_leave_days: number;
used_leave_days: number;
available_leave_days: number;
remaining_leave_days: number;
end_reason: App.Domains.Workforce.Domain.Enums.DriverContractEndReason | null;
end_reason_label: string | null;
end_notes: string | null;
is_editable: boolean;
is_deletable: boolean;
created_at: string;
};
export type AdminDriverContractPageData = {
contracts: Array<App.Domains.Workforce.Application.Data.AdminDriverContractListItemData>;
pagination: App.Shared.Data.PaginationData;
};
export type AdminDriverDetailData = {
id: string;
user_id: string;
name: string | null;
email: string | null;
phone: string | null;
adresse: string | null;
is_active: boolean;
is_available: boolean;
agent_code: string | null;
agent_id: string | null;
license_number: string | null;
created_at: string;
booking_stats: App.Domains.Workforce.Application.Data.AdminDriverBookingStatsData;
commission_stats: App.Domains.Workforce.Application.Data.AdminDriverCommissionStatsData;
subscription_revenue: App.Domains.Workforce.Application.Data.AdminDriverSubscriptionRevenueData;
active_contract: App.Domains.Workforce.Application.Data.AdminDriverActiveContractData | null;
recent_bookings: Array<App.Domains.Workforce.Application.Data.AdminDriverRecentBookingData>;
situation: App.Domains.Finance.Application.Data.AdminDriverSituationData;
internal_assignment: App.Domains.Fleet.Application.Data.AdminInternalAssignmentData | null;
};
export type AdminDriverLeaveDetailData = {
id: string;
user_id: string;
name: string | null;
email: string | null;
phone: string | null;
has_active_contract: boolean;
contract_start: string | null;
contract_months: number | null;
leave_days_per_month: number;
total_leave_days: number;
leave_days_used: number;
available_leave_days: number;
remaining_leave_days: number;
pending: Array<App.Domains.Workforce.Application.Data.LeaveRequestData>;
ongoing: App.Domains.Workforce.Application.Data.LeaveRequestData | null;
history: Array<App.Domains.Workforce.Application.Data.LeaveRequestData>;
};
export type AdminDriverLeavePageData = {
drivers: Array<App.Domains.Workforce.Application.Data.AdminDriverLeaveSummaryData>;
pagination: App.Shared.Data.PaginationData;
contract_months_options: Array<number>;
pending_requests_total: number;
};
export type AdminDriverLeaveSummaryData = {
id: string;
user_id: string;
name: string | null;
has_active_contract: boolean;
contract_months: number | null;
leave_days_per_month: number;
total_leave_days: number;
leave_days_used: number;
available_leave_days: number;
remaining_leave_days: number;
is_on_leave: boolean;
ongoing_since: string | null;
pending_requests: number;
};
export type AdminDriverListItemData = {
id: string;
user_id: string;
name: string | null;
email: string | null;
phone: string | null;
license_number: string | null;
is_active: boolean;
is_available: boolean;
vehicle_number: string | null;
vehicle_type: string | null;
total_trips: number;
created_at: string;
};
export type AdminDriverPageData = {
drivers: Array<App.Domains.Workforce.Application.Data.AdminDriverListItemData>;
pagination: App.Shared.Data.PaginationData;
stats: App.Domains.Workforce.Application.Data.AdminDriverStatsData;
};
export type AdminDriverRecentBookingData = {
id: string;
status: App.Domains.Booking.Domain.Enums.BookingStatus;
from_location: string;
to_location: string;
pickup_at: string;
driver_earning: number;
commission: number;
};
export type AdminDriverStatsData = {
total: number;
active: number;
inactive: number;
available: number;
};
export type AdminDriverSubscriptionRevenueData = {
total_due: number;
total_paid: number;
balance_due: number;
unallocated_paid: number;
subscriptions: Array<App.Domains.Workforce.Application.Data.AdminDriverSubscriptionRevenueItemData>;
};
export type AdminDriverSubscriptionRevenueItemData = {
subscription_id: string;
booking_number: string;
client_name: string | null;
bookings_count: number;
amount: number;
paid: number;
balance_due: number;
};
export type AdminLeaveRequestData = {
id: string;
driver_id: string;
driver_name: string | null;
start_date: string;
requested_days: number;
expected_end_date: string | null;
available_leave_days: number;
has_active_contract: boolean;
requested_at: string;
};
export type AdminOwnerOptionData = {
id: string;
name: string | null;
phone: string | null;
vehicles: Array<App.Domains.Workforce.Application.Data.AdminOwnerVehicleOptionData>;
};
export type AdminOwnerRenewalOptionData = {
id: string;
name: string | null;
phone: string | null;
vehicles: Array<App.Domains.Workforce.Application.Data.AdminOwnerRenewalVehicleOptionData>;
};
export type AdminOwnerRenewalVehicleOptionData = {
id: string;
vehicle_number: string;
vehicle_type: string | null;
color: string | null;
total_months: number;
months_used: number;
remaining_months: number;
suggested_start_date: string;
vehicle_contract_id: string;
};
export type AdminOwnerVehicleOptionData = {
id: string;
vehicle_number: string;
vehicle_type: string | null;
color: string | null;
contract_months: number | null;
contract_start_date: string | null;
};
export type CreateDriverData = {
name: string;
email: string | null;
phone: string;
password: string;
adresse: string | null;
license_number: string;
agent_code: string | null;
agent_id: string | null;
contract_mode: 'new' | 'renewal';
owner_id: string | null;
vehicle_id: string | null;
contract_months: number | null;
start_date: string | null;
renewal_agent_code: string | null;
renewal_agent_id: string | null;
renewal_owner_id: string | null;
renewal_vehicle_id: string | null;
renewal_contract_months: number | null;
renewal_start_date: string | null;
};
export type DriverContractStartDateData = {
start_date: string;
};
export type DriverLeavesData = {
leave_days_per_month: number;
total_leave_days: number;
leave_days_used: number;
available_leave_days: number;
remaining_leave_days: number;
pending: Array<App.Domains.Workforce.Application.Data.LeaveRequestData>;
ongoing: App.Domains.Workforce.Application.Data.LeaveRequestData | null;
history: Array<App.Domains.Workforce.Application.Data.LeaveRequestData>;
rejected: Array<App.Domains.Workforce.Application.Data.LeaveRequestData>;
can_request: boolean;
contract_started: boolean;
contract_start_date: string | null;
};
export type EndDriverContractData = {
end_date: string;
end_reason: 'demission' | 'abandon' | 'fin_contrat' | 'autre';
end_notes: string | null;
};
export type EndLeaveData = {
end_date: string;
};
export type LeavePeriodData = {
start_date: string;
requested_days: number;
};
export type LeaveRequestData = {
id: string;
status: App.Domains.Workforce.Domain.Enums.LeaveStatus;
start_date: string;
end_date: string | null;
requested_days: number;
effective_days: number | null;
expected_end_date: string | null;
is_overdue: boolean;
is_historical: boolean;
rejection_reason: string | null;
requested_at: string;
};
export type RejectLeaveData = {
rejection_reason: string;
};
export type RequestLeaveData = {
start_date: string;
requested_days: number;
};
export type ToggleDriverStatusData = {
is_active: boolean;
};
export type UpdateDriverContractData = {
start_date: string;
contract_months: number;
vehicle_id: string | null;
};
export type UpdateDriverData = {
name: string;
email: string | null;
phone: string;
adresse: string | null;
license_number: string;
agent_code: string | null;
agent_id: string | null;
owner_mode: 'none' | 'existing' | 'renewal';
owner_id: string | null;
vehicle_id: string | null;
existing_contract_months: number | null;
existing_start_date: string | null;
renewal_agent_code: string | null;
renewal_agent_id: string | null;
renewal_owner_id: string | null;
renewal_vehicle_id: string | null;
renewal_contract_months: number | null;
renewal_start_date: string | null;
};
export type UpdateDriverPasswordData = {
password: string;
};
}
declare namespace App.Domains.Workforce.Domain.Enums {
export type DriverContractEndReason = 'demission' | 'abandon' | 'fin_contrat' | 'autre' | 'new_contract';
export type DriverContractStatus = 'active' | 'ended';
export type LeaveStatus = 'pending' | 'ongoing' | 'completed' | 'rejected';
}
declare namespace App.Shared.Data {
export type BaseData = {
};
export type DashboardTodoData = {
type: 'booking_unassigned' | 'bookings_unassigned_more' | 'vehicle_immobilized' | 'payments_pending' | 'statements_draft' | 'quote_awaiting' | 'contract_to_settle' | 'leave_requests' | 'driver_start';
urgency: 'high' | 'medium' | 'normal';
target_id: string | null;
label: string | null;
at: string | null;
from: string | null;
to: string | null;
count: number | null;
amount: number | null;
month: string | null;
};
export type FilterOptionData = {
id: string;
label: string;
hint: string | null;
};
export type FilterOptionsData = {
options: Array<App.Shared.Data.FilterOptionData>;
};
export type ListDayData = {
date: string;
count: number;
amount: number | null;
unassigned: number | null;
pending: number | null;
};
export type ListTotalData = {
count: number;
amount: number;
};
export type MessageData = {
message: string;
};
export type NamedLinkData = {
id: string | null;
name: string;
};
export type PaginationData = {
current_page: number;
last_page: number;
per_page: number;
total: number;
};
}
