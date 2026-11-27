# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Primary users are ISP/WISP operators who need to sell and manage PPPoE broadband and Wi-Fi hotspot services. Their work includes managing subscribers, plans, routers, payments, active sessions, and customer communications. Hotspot customers are a secondary audience: they purchase access or redeem vouchers through a captive portal.

## Product Purpose

AlphaConnect helps ISPs operate subscriber services and hotspot access from one web application. The stated business goal is to support ISP sales growth by making both broadband and hotspot services easier to sell and manage; sales outcomes are not independently evidenced in the repository.

## Positioning

The current implementation combines PPPoE subscriber operations with hotspot portals and vouchers, billing and payment workflows, network integrations, and SMS outreach. This is a description of the codebase, not a verified market claim.

## Operating Context

ISP staff use the authenticated web application for subscriber, package, network, billing, support, and outreach workflows. Hotspot customers use a separate captive-portal flow at a Wi-Fi site to pay by phone or redeem a voucher, then authenticate through the network. Operations depend on configured routers, FreeRADIUS, payment/SMS providers, and background processing or scheduled retries.

## Capabilities and Constraints

- The application includes PPPoE subscriber management and session monitoring, hotspot sites/themes/captive portals, vouchers, router and equipment management, subscriber payments, billing, support, leads, and SMS outreach.
- The documented integration path uses MikroTik RouterOS, FreeRADIUS, Safaricom Daraja for M-Pesa, and TalkSasa for SMS. Current payment and phone-number examples use KES and Kenya's `254` country code; broader market scope is not confirmed.
- The codebase is a Laravel 12/PHP web application using Inertia and Vue. FreeRADIUS data is handled through a separate database connection; RouterOS and provider operations require external service configuration.
- Availability and completion of payment, provisioning, and SMS flows depend on those external services and the configured worker/scheduler paths.
- The implementation contains tenant-linked records and workflows, but the intended tenant model and supported organization types are not otherwise specified.

## Brand Commitments

The current application name is AlphaConnect. Some in-app documentation references Centipid or Centipid Billing; the relationship between those names and the canonical product/documentation brand is undecided. No binding product voice or other brand rules have been established.

## Evidence on Hand

- Implemented workflows and labels are present in `routes/web.php`, `resources/js/Components/SidebarNavigation.vue`, and the corresponding Laravel controllers and Vue pages.
- Payment, RouterOS, FreeRADIUS, and customer connection flows are documented in [Payment Activation and RouterOS Connection Architecture](../02-architecture/Payment%20Activation%20and%20RouterOS%20Connection%20Architecture.md) and [Roles and Data Flow](../02-architecture/Roles%20and%20Data%20Flow.md).
- SMS lifecycle behavior is documented in [AlphaConnect SMS Lifecycle](../03-modules/messaging/AlphaConnect_SMS_Lifecycle.md).
- The repository contains no verified customer testimonials, case studies, or evidence that the product has increased sales. Do not invent these.

## Product Principles

- Support both PPPoE broadband and hotspot access as first-class service types.
- Make subscriber, service, payment, and provisioning status clear to operators.
- Automate network provisioning while treating routers, RADIUS, and providers as external dependencies.
- Preserve recovery paths for delayed or failed payment, provisioning, and messaging operations.