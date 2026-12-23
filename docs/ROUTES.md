# BuyingCore Routes

*Generated from `routes/web.php` by a script; do not edit by hand. Regenerate after changing routes.*

Total: **250** routes (`php artisan route:list` shows 251 in a local environment: Laravel's own storage route). The eight payment-provider rows below were written by hand because the generator reads the provider loop in `routes/web.php` only once; the Public heading count may be off by that. BuyingCore is a server-rendered application: there is **no REST API** and no `routes/api.php`.
JSON responses exist only for the chat widget and message polling (marked **JSON**).

Middleware shown is the full list applied to the route (group middleware first). `permission:a,b` means *any of* the listed permissions. Every non-GET request also needs the CSRF token. Customer-area controllers further scope data with `forCustomer` (other users' records return 404), and admin controllers authorize with Form Requests and Policies in addition to the middleware shown.

## Public

10 routes

| Method | Path | Name | Controller action | Middleware |
|---|---|---|---|---|
| GET | `/` | `home` | `HomeController@index` | - |
| GET | `/products` | `catalog.index` | `CatalogController@index` | - |
| GET | `/products/{slug}` | `catalog.show` | `CatalogController@show` | - |
| GET | `/track` | `tracking.show` | `TrackingController@show` | `throttle:tracking-lookup` |
| GET | `/terms` | `terms` | `PageController@terms` | - |
| POST | `/payments/sslcommerz/success` | `payments.sslcommerz.success` | `Payments\GatewayCallbackController@success` | `throttle:120,1` (no session, no CSRF) |
| GET, POST | `/payments/sslcommerz/fail` | `payments.sslcommerz.fail` | `Payments\GatewayCallbackController@fail` | `throttle:120,1` (no session, no CSRF) |
| GET, POST | `/payments/sslcommerz/cancel` | `payments.sslcommerz.cancel` | `Payments\GatewayCallbackController@cancel` | `throttle:120,1` (no session, no CSRF) |
| POST | `/payments/sslcommerz/ipn` | `payments.sslcommerz.ipn` | `Payments\GatewayCallbackController@ipn` | `throttle:120,1` (no session, no CSRF) |
| POST | `/payments/aamarpay/success` | `payments.aamarpay.success` | `Payments\GatewayCallbackController@success` | `throttle:120,1` (no session, no CSRF) |
| GET, POST | `/payments/aamarpay/fail` | `payments.aamarpay.fail` | `Payments\GatewayCallbackController@fail` | `throttle:120,1` (no session, no CSRF) |
| GET, POST | `/payments/aamarpay/cancel` | `payments.aamarpay.cancel` | `Payments\GatewayCallbackController@cancel` | `throttle:120,1` (no session, no CSRF) |
| POST | `/payments/aamarpay/ipn` | `payments.aamarpay.ipn` | `Payments\GatewayCallbackController@ipn` | `throttle:120,1` (no session, no CSRF) |
| GET | `/supplier` | `supplier.dashboard` | `Supplier\PortalController@dashboard` | `auth`, `active`, `password.changed`, `role:supplier` |
| GET | `/supplier/orders/{purchaseOrder}` | `supplier.orders.show` | `Supplier\PortalController@show` | `auth`, `active`, `password.changed`, `role:supplier` |
| POST | `/supplier/orders/{purchaseOrder}/confirm` | `supplier.orders.confirm` | `Supplier\PortalController@confirm` | `auth`, `active`, `password.changed`, `role:supplier`, `throttle:30,1` |

## Authentication (guests)

11 routes

| Method | Path | Name | Controller action | Middleware |
|---|---|---|---|---|
| GET | `/register` | `register` | `Auth\RegisterController@create` | `guest` |
| POST | `/register` | - | `Auth\RegisterController@store` | `guest`, `throttle:register` |
| GET | `/login` | `login` | `Auth\LoginController@create` | `guest` |
| POST | `/login` | - | `Auth\LoginController@store` | `guest`, `throttle:login` |
| GET | `/two-factor` | `two-factor.challenge` | `Auth\TwoFactorChallengeController@show` | `guest` |
| POST | `/two-factor` | `two-factor.verify` | `Auth\TwoFactorChallengeController@verify` | `guest`, `throttle:two-factor` |
| POST | `/two-factor/cancel` | `two-factor.cancel` | `Auth\TwoFactorChallengeController@cancel` | `guest` |
| GET | `/forgot-password` | `password.request` | `Auth\PasswordResetController@request` | `guest` |
| POST | `/forgot-password` | `password.email` | `Auth\PasswordResetController@email` | `guest`, `throttle:password-reset` |
| GET | `/reset-password/{token}` | `password.reset` | `Auth\PasswordResetController@show` | `guest` |
| POST | `/reset-password` | `password.update` | `Auth\PasswordResetController@update` | `guest`, `throttle:password-reset` |

## Authentication (session)

4 routes

| Method | Path | Name | Controller action | Middleware |
|---|---|---|---|---|
| GET | `/verify-email` | `verification.notice` | `Auth\OtpController@show` | - |
| POST | `/verify-email` | `verification.verify` | `Auth\OtpController@verify` | `throttle:otp-verify` |
| POST | `/verify-email/resend` | `verification.resend` | `Auth\OtpController@resend` | `throttle:otp-resend` |
| POST | `/logout` | `logout` | `Auth\LoginController@destroy` | `auth` |

## Signed-in, any role

5 routes

| Method | Path | Name | Controller action | Middleware |
|---|---|---|---|---|
| GET | `/password/change` | `password.force` | `Auth\PasswordChangeController@edit` | `auth`, `active`, `password.changed`, `two-factor` |
| PUT | `/password/change` | `password.force.update` | `Auth\PasswordChangeController@update` | `auth`, `active`, `password.changed`, `two-factor` |
| GET | `/assistant/latest` **JSON** | `assistant.latest` | `AssistantController@latest` | `auth`, `active`, `password.changed`, `two-factor` |
| GET | `/assistant/conversations/{conversation}` **JSON** | `assistant.history` | `AssistantController@history` | `auth`, `active`, `password.changed`, `two-factor` |
| POST | `/assistant/ask` **JSON** | `assistant.ask` | `AssistantController@ask` | `auth`, `active`, `password.changed`, `two-factor`, `throttle:assistant` |

## Customer area (/account)

28 routes

| Method | Path | Name | Controller action | Middleware |
|---|---|---|---|---|
| GET | `/account` | `customer.dashboard` | `Customer\DashboardController@index` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/orders` | `customer.orders.index` | `Customer\OrderController@index` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/orders/new` | `customer.orders.create` | `Customer\OrderController@create` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/orders` | `customer.orders.store` | `Customer\OrderController@store` | `auth`, `active`, `password.changed`, `role:customer`, `throttle:order-submit` |
| GET | `/account/orders/{orderNumber}` | `customer.orders.show` | `Customer\OrderController@show` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/orders/{orderNumber}/slip` | `customer.orders.slip` | `Customer\OrderController@slip` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/orders/{orderNumber}/slip.pdf` | `customer.orders.slip.pdf` | `Customer\OrderController@slipPdf` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/orders/{orderNumber}/cancel` | `customer.orders.cancel` | `Customer\OrderController@cancel` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/enquiries` | `customer.enquiries.index` | `Customer\EnquiryController@index` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/enquiries/new` | `customer.enquiries.create` | `Customer\EnquiryController@create` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/enquiries` | `customer.enquiries.store` | `Customer\EnquiryController@store` | `auth`, `active`, `password.changed`, `role:customer`, `throttle:order-submit` |
| GET | `/account/enquiries/{enquiryNumber}` | `customer.enquiries.show` | `Customer\EnquiryController@show` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/enquiries/{enquiryNumber}/withdraw` | `customer.enquiries.withdraw` | `Customer\EnquiryController@withdraw` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/quotations/{quotationNumber}` | `customer.quotations.show` | `Customer\QuotationController@show` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/quotations/{quotationNumber}/decide` | `customer.quotations.decide` | `Customer\QuotationController@decide` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/invoices` | `customer.invoices.index` | `Customer\InvoiceController@index` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/invoices/{invoiceNumber}` | `customer.invoices.show` | `Customer\InvoiceController@show` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/invoices/{invoiceNumber}/pdf` | `customer.invoices.pdf` | `Customer\InvoiceController@pdf` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/invoices/{invoiceNumber}/pay` | `customer.invoices.pay` | `Customer\OnlinePaymentController@start` | `auth`, `active`, `password.changed`, `role:customer`, `throttle:10,1` |
| GET | `/account/deliveries/{challanNumber}/challan.pdf` | `customer.deliveries.challan` | `Customer\DeliveryController@challan` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/messages` | `customer.messages.index` | `Customer\MessageController@index` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/messages` | `customer.messages.store` | `Customer\MessageController@store` | `auth`, `active`, `password.changed`, `role:customer`, `throttle:message-send` |
| GET | `/account/messages/poll` **JSON** | `customer.messages.poll` | `Customer\MessageController@poll` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/notifications` | `customer.notifications.index` | `Customer\NotificationController@index` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/notifications/read-all` | `customer.notifications.read-all` | `Customer\NotificationController@readAll` | `auth`, `active`, `password.changed`, `role:customer` |
| POST | `/account/notifications/{id}/read` | `customer.notifications.read` | `Customer\NotificationController@read` | `auth`, `active`, `password.changed`, `role:customer` |
| GET | `/account/profile` | `customer.profile.edit` | `Customer\ProfileController@edit` | `auth`, `active`, `password.changed`, `role:customer` |
| PUT | `/account/profile` | `customer.profile.update` | `Customer\ProfileController@update` | `auth`, `active`, `password.changed`, `role:customer` |

## Admin panel (/admin)

186 routes

| Method | Path | Name | Controller action | Middleware |
|---|---|---|---|---|
| GET | `/admin/security` | `admin.security.show` | `Admin\SecurityController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff` |
| POST | `/admin/security/two-factor` | `admin.security.start` | `Admin\SecurityController@start` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff` |
| POST | `/admin/security/two-factor/confirm` | `admin.security.confirm` | `Admin\SecurityController@confirm` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `throttle:two-factor` |
| DELETE | `/admin/security/two-factor` | `admin.security.disable` | `Admin\SecurityController@disable` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `throttle:two-factor` |
| POST | `/admin/security/recovery-codes` | `admin.security.recovery-codes` | `Admin\SecurityController@recoveryCodes` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `throttle:two-factor` |
| GET | `/admin` | `admin.dashboard` | `Admin\DashboardController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff` |
| GET | `/admin/orders` | `admin.orders.index` | `Admin\OrderController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| GET | `/admin/orders/export` | `admin.orders.export` | `Admin\OrderController@export` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/orders/bulk-status` | `admin.orders.bulk-status` | `Admin\OrderController@bulkStatus` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| GET | `/admin/orders/{order}` | `admin.orders.show` | `Admin\OrderController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| GET | `/admin/orders/{order}/edit` | `admin.orders.edit` | `Admin\OrderController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| PUT | `/admin/orders/{order}` | `admin.orders.update` | `Admin\OrderController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/orders/{order}/status` | `admin.orders.status` | `Admin\OrderController@status` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/orders/{order}/cancel` | `admin.orders.cancel` | `Admin\OrderController@cancel` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/orders/{order}/factory` | `admin.orders.factory` | `Admin\OrderFactoryController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| GET | `/admin/orders/{order}/slip` | `admin.orders.slip` | `Admin\OrderController@slip` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| GET | `/admin/orders/{order}/slip.pdf` | `admin.orders.slip.pdf` | `Admin\OrderController@slipPdf` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| GET | `/admin/ta` | `admin.ta.index` | `Admin\TaController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/orders/{order}/ta/generate` | `admin.ta.generate` | `Admin\TaController@generate` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/orders/{order}/ta` | `admin.ta.store` | `Admin\TaController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| PUT | `/admin/ta/{milestone}` | `admin.ta.update` | `Admin\TaController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/ta/{milestone}/complete` | `admin.ta.complete` | `Admin\TaController@complete` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| POST | `/admin/ta/{milestone}/reopen` | `admin.ta.reopen` | `Admin\TaController@reopen` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| DELETE | `/admin/ta/{milestone}` | `admin.ta.destroy` | `Admin\TaController@destroy` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders` |
| GET | `/admin/production` | `admin.production.index` | `Admin\ProductionController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:production` |
| GET | `/admin/orders/{order}/production` | `admin.production.show` | `Admin\ProductionController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:production` |
| POST | `/admin/orders/{order}/production` | `admin.production.store` | `Admin\ProductionController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:production` |
| PUT | `/admin/production/{entry}` | `admin.production.update` | `Admin\ProductionController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:production` |
| DELETE | `/admin/production/{entry}` | `admin.production.destroy` | `Admin\ProductionController@destroy` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:production` |
| GET | `/admin/deliveries` | `admin.deliveries.index` | `Admin\DeliveryController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| GET | `/admin/orders/{order}/deliveries/create` | `admin.deliveries.create` | `Admin\DeliveryController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| POST | `/admin/orders/{order}/deliveries` | `admin.deliveries.store` | `Admin\DeliveryController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| GET | `/admin/deliveries/{delivery}` | `admin.deliveries.show` | `Admin\DeliveryController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| GET | `/admin/deliveries/{delivery}/edit` | `admin.deliveries.edit` | `Admin\DeliveryController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| PUT | `/admin/deliveries/{delivery}` | `admin.deliveries.update` | `Admin\DeliveryController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| POST | `/admin/deliveries/{delivery}/status` | `admin.deliveries.status` | `Admin\DeliveryController@status` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| GET | `/admin/deliveries/{delivery}/challan` | `admin.deliveries.challan` | `Admin\DeliveryController@challan` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| GET | `/admin/deliveries/{delivery}/challan.pdf` | `admin.deliveries.challan.pdf` | `Admin\DeliveryController@challanPdf` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:deliveries` |
| GET | `/admin/invoices` | `admin.invoices.index` | `Admin\InvoiceController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| GET | `/admin/orders/{order}/invoices/create` | `admin.invoices.create` | `Admin\InvoiceController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| POST | `/admin/orders/{order}/invoices` | `admin.invoices.store` | `Admin\InvoiceController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| GET | `/admin/invoices/{invoice}` | `admin.invoices.show` | `Admin\InvoiceController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| GET | `/admin/invoices/{invoice}/edit` | `admin.invoices.edit` | `Admin\InvoiceController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| PUT | `/admin/invoices/{invoice}` | `admin.invoices.update` | `Admin\InvoiceController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| POST | `/admin/invoices/{invoice}/issue` | `admin.invoices.issue` | `Admin\InvoiceController@issue` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| POST | `/admin/invoices/{invoice}/cancel` | `admin.invoices.cancel` | `Admin\InvoiceController@cancel` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| POST | `/admin/invoices/{invoice}/email` | `admin.invoices.email` | `Admin\InvoiceController@email` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| GET | `/admin/invoices/{invoice}/print` | `admin.invoices.print` | `Admin\InvoiceController@html` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| GET | `/admin/invoices/{invoice}/pdf` | `admin.invoices.pdf` | `Admin\InvoiceController@pdf` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:invoices` |
| GET | `/admin/online-payments` | `admin.online-payments.index` | `Admin\OnlinePaymentController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:payments` |
| POST | `/admin/invoices/{invoice}/payments` | `admin.payments.store` | `Admin\PaymentController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:payments` |
| POST | `/admin/invoices/{invoice}/payments/{payment}/reverse` | `admin.payments.reverse` | `Admin\PaymentController@reverse` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:payments` |
| GET | `/admin/follow-ups` | `admin.followups.index` | `Admin\FollowUpController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders,invoices` |
| POST | `/admin/follow-ups` | `admin.followups.store` | `Admin\FollowUpController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders,invoices` |
| PATCH | `/admin/follow-ups/{task}` | `admin.followups.update` | `Admin\FollowUpController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:orders,invoices` |
| GET | `/admin/customers` | `admin.customers.index` | `Admin\CustomerController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:customers` |
| GET | `/admin/customers/{customer}` | `admin.customers.show` | `Admin\CustomerController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:customers` |
| POST | `/admin/customers/{customer}/toggle` | `admin.customers.toggle` | `Admin\CustomerController@toggle` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:customers` |
| GET | `/admin/products` | `admin.products.index` | `Admin\ProductController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| GET | `/admin/products/create` | `admin.products.create` | `Admin\ProductController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| POST | `/admin/products` | `admin.products.store` | `Admin\ProductController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| GET | `/admin/products/{product}/edit` | `admin.products.edit` | `Admin\ProductController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| PUT | `/admin/products/{product}` | `admin.products.update` | `Admin\ProductController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| DELETE | `/admin/products/{product}` | `admin.products.destroy` | `Admin\ProductController@destroy` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| POST | `/admin/products/{product}/stock` | `admin.products.stock` | `Admin\ProductController@adjustStock` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| GET | `/admin/categories` | `admin.categories.index` | `Admin\CategoryController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| GET | `/admin/categories/create` | `admin.categories.create` | `Admin\CategoryController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| POST | `/admin/categories` | `admin.categories.store` | `Admin\CategoryController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| GET | `/admin/categories/{category}/edit` | `admin.categories.edit` | `Admin\CategoryController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| PUT | `/admin/categories/{category}` | `admin.categories.update` | `Admin\CategoryController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| DELETE | `/admin/categories/{category}` | `admin.categories.destroy` | `Admin\CategoryController@destroy` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:products` |
| GET | `/admin/enquiries` | `admin.enquiries.index` | `Admin\EnquiryController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/enquiries/create` | `admin.enquiries.create` | `Admin\EnquiryController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/enquiries` | `admin.enquiries.store` | `Admin\EnquiryController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/enquiries/{enquiry}` | `admin.enquiries.show` | `Admin\EnquiryController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/enquiries/{enquiry}/edit` | `admin.enquiries.edit` | `Admin\EnquiryController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| PUT | `/admin/enquiries/{enquiry}` | `admin.enquiries.update` | `Admin\EnquiryController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/enquiries/{enquiry}/review` | `admin.enquiries.review` | `Admin\EnquiryController@review` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/enquiries/{enquiry}/close` | `admin.enquiries.close` | `Admin\EnquiryController@close` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/enquiries/{enquiry}/styles` | `admin.styles.store` | `Admin\StyleController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/styles/{style}/edit` | `admin.styles.edit` | `Admin\StyleController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| PUT | `/admin/styles/{style}` | `admin.styles.update` | `Admin\StyleController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| DELETE | `/admin/styles/{style}` | `admin.styles.destroy` | `Admin\StyleController@destroy` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/styles/{style}/costing` | `admin.costings.edit` | `Admin\CostingController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| PUT | `/admin/styles/{style}/costing` | `admin.costings.update` | `Admin\CostingController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/styles/{style}/techpack` | `admin.techpack.edit` | `Admin\StyleTechPackController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| PUT | `/admin/styles/{style}/bom` | `admin.techpack.bom` | `Admin\StyleTechPackController@saveBom` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/styles/{style}/files` | `admin.techpack.upload` | `Admin\StyleTechPackController@upload` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/style-files/{file}` | `admin.techpack.download` | `Admin\StyleTechPackController@download` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| DELETE | `/admin/style-files/{file}` | `admin.techpack.delete` | `Admin\StyleTechPackController@destroy` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/styles/{style}/samples` | `admin.samples.store` | `Admin\SampleController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/samples/{sample}/status` | `admin.samples.status` | `Admin\SampleController@status` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/quotations` | `admin.quotations.index` | `Admin\QuotationController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/enquiries/{enquiry}/quotations/create` | `admin.quotations.create` | `Admin\QuotationController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/enquiries/{enquiry}/quotations` | `admin.quotations.store` | `Admin\QuotationController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/quotations/{quotation}` | `admin.quotations.show` | `Admin\QuotationController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| GET | `/admin/quotations/{quotation}/edit` | `admin.quotations.edit` | `Admin\QuotationController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| PUT | `/admin/quotations/{quotation}` | `admin.quotations.update` | `Admin\QuotationController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/quotations/{quotation}/send` | `admin.quotations.send` | `Admin\QuotationController@send` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/quotations/{quotation}/decide` | `admin.quotations.decide` | `Admin\QuotationController@decide` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising` |
| POST | `/admin/quotations/{quotation}/convert` | `admin.quotations.convert` | `Admin\QuotationController@convert` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:merchandising`, `permission:orders` |
| GET | `/admin/lc` | `admin.lc.index` | `Admin\ExportLcController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/lc/create` | `admin.lc.create` | `Admin\ExportLcController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/lc` | `admin.lc.store` | `Admin\ExportLcController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/lc/{lc}` | `admin.lc.show` | `Admin\ExportLcController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/lc/{lc}/edit` | `admin.lc.edit` | `Admin\ExportLcController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| PUT | `/admin/lc/{lc}` | `admin.lc.update` | `Admin\ExportLcController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/lc/{lc}/close` | `admin.lc.close` | `Admin\ExportLcController@close` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/lc/{lc}/cancel` | `admin.lc.cancel` | `Admin\ExportLcController@cancel` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/lc/{lc}/b2b` | `admin.b2b.store` | `Admin\BackToBackLcController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| PUT | `/admin/b2b/{b2b}` | `admin.b2b.update` | `Admin\BackToBackLcController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/b2b/{b2b}/settle` | `admin.b2b.settle` | `Admin\BackToBackLcController@settle` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/b2b/{b2b}/cancel` | `admin.b2b.cancel` | `Admin\BackToBackLcController@cancel` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/shipments` | `admin.shipments.index` | `Admin\ShipmentController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/lc/{lc}/shipments/create` | `admin.shipments.create` | `Admin\ShipmentController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/lc/{lc}/shipments` | `admin.shipments.store` | `Admin\ShipmentController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/shipments/{shipment}` | `admin.shipments.show` | `Admin\ShipmentController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/shipments/{shipment}/edit` | `admin.shipments.edit` | `Admin\ShipmentController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| PUT | `/admin/shipments/{shipment}` | `admin.shipments.update` | `Admin\ShipmentController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/shipments/{shipment}/issue` | `admin.shipments.issue` | `Admin\ShipmentController@issue` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/shipments/{shipment}/shipping` | `admin.shipments.shipping` | `Admin\ShipmentController@shipping` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| POST | `/admin/shipments/{shipment}/cancel` | `admin.shipments.cancel` | `Admin\ShipmentController@cancel` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/shipments/{shipment}/documents/{doc}` | `admin.shipments.document` | `Admin\ShipmentDocumentController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/shipments/{shipment}/documents/{doc}.pdf` | `admin.shipments.document.pdf` | `Admin\ShipmentDocumentController@pdf` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:commercial` |
| GET | `/admin/suppliers` | `admin.suppliers.index` | `Admin\SupplierController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/suppliers/create` | `admin.suppliers.create` | `Admin\SupplierController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/suppliers` | `admin.suppliers.store` | `Admin\SupplierController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/suppliers/{supplier}` | `admin.suppliers.show` | `Admin\SupplierController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/suppliers/{supplier}/edit` | `admin.suppliers.edit` | `Admin\SupplierController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| PUT | `/admin/suppliers/{supplier}` | `admin.suppliers.update` | `Admin\SupplierController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/suppliers/{supplier}/capacity` | `admin.suppliers.capacity` | `Admin\FactoryComplianceController@capacity` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/suppliers/{supplier}/certificates` | `admin.suppliers.certificates.add` | `Admin\FactoryComplianceController@addCertificate` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| DELETE | `/admin/suppliers/{supplier}/certificates/{certificate}` | `admin.suppliers.certificates.remove` | `Admin\FactoryComplianceController@removeCertificate` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/suppliers/{supplier}/logins` | `admin.suppliers.logins.store` | `Admin\SupplierLoginController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/suppliers/{supplier}/logins/{login}/toggle` | `admin.suppliers.logins.toggle` | `Admin\SupplierLoginController@toggle` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/materials` | `admin.materials.index` | `Admin\MaterialController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/materials/create` | `admin.materials.create` | `Admin\MaterialController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/materials` | `admin.materials.store` | `Admin\MaterialController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/materials/{material}` | `admin.materials.show` | `Admin\MaterialController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/materials/{material}/edit` | `admin.materials.edit` | `Admin\MaterialController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| PUT | `/admin/materials/{material}` | `admin.materials.update` | `Admin\MaterialController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/materials/{material}/toggle` | `admin.materials.toggle` | `Admin\MaterialController@toggle` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/materials/{material}/receive` | `admin.materials.receive` | `Admin\MaterialController@receive` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/materials/{material}/issue` | `admin.materials.issue` | `Admin\MaterialController@issue` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/materials/{material}/adjust` | `admin.materials.adjust` | `Admin\MaterialController@adjust` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/suppliers/{supplier}/toggle` | `admin.suppliers.toggle` | `Admin\SupplierController@toggle` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/purchases` | `admin.purchases.index` | `Admin\PurchaseOrderController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/purchases/create` | `admin.purchases.create` | `Admin\PurchaseOrderController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/purchases` | `admin.purchases.store` | `Admin\PurchaseOrderController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/purchases/{purchaseOrder}` | `admin.purchases.show` | `Admin\PurchaseOrderController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/purchases/{purchaseOrder}/edit` | `admin.purchases.edit` | `Admin\PurchaseOrderController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| PUT | `/admin/purchases/{purchaseOrder}` | `admin.purchases.update` | `Admin\PurchaseOrderController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/purchases/{purchaseOrder}/place` | `admin.purchases.place` | `Admin\PurchaseOrderController@place` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/purchases/{purchaseOrder}/receive` | `admin.purchases.receive` | `Admin\PurchaseOrderController@receive` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/purchases/{purchaseOrder}/payments` | `admin.purchases.pay` | `Admin\PurchaseOrderController@pay` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| POST | `/admin/purchases/{purchaseOrder}/cancel` | `admin.purchases.cancel` | `Admin\PurchaseOrderController@cancel` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:suppliers` |
| GET | `/admin/qc` | `admin.qc.index` | `Admin\QcController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| GET | `/admin/qc/create` | `admin.qc.create` | `Admin\QcController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| POST | `/admin/qc` | `admin.qc.store` | `Admin\QcController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| GET | `/admin/qc/aql/create` | `admin.qc.aql.create` | `Admin\QcController@createAql` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| POST | `/admin/qc/aql` | `admin.qc.aql.store` | `Admin\QcController@storeAql` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| GET | `/admin/qc/{inspection}/report` | `admin.qc.report` | `Admin\QcController@report` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| GET | `/admin/qc/{inspection}/report.pdf` | `admin.qc.report.pdf` | `Admin\QcController@reportPdf` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| GET | `/admin/qc/{inspection}` | `admin.qc.show` | `Admin\QcController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:qc` |
| GET | `/admin/accounts` | `admin.accounts.index` | `Admin\AccountsController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:accounts` |
| GET | `/admin/expenses` | `admin.expenses.index` | `Admin\ExpenseController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:accounts` |
| GET | `/admin/expenses/create` | `admin.expenses.create` | `Admin\ExpenseController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:accounts` |
| POST | `/admin/expenses` | `admin.expenses.store` | `Admin\ExpenseController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:accounts` |
| POST | `/admin/expenses/{expense}/void` | `admin.expenses.void` | `Admin\ExpenseController@void` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:accounts` |
| GET | `/admin/messages` | `admin.messages.index` | `Admin\MessageController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:messages` |
| GET | `/admin/messages/{customer}` | `admin.messages.show` | `Admin\MessageController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:messages` |
| POST | `/admin/messages/{customer}` | `admin.messages.reply` | `Admin\MessageController@reply` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:messages`, `throttle:message-send` |
| GET | `/admin/messages/{customer}/poll` **JSON** | `admin.messages.poll` | `Admin\MessageController@poll` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:messages` |
| GET | `/admin/reports` | `admin.reports.index` | `Admin\ReportController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:reports` |
| GET | `/admin/reports/{type}` | `admin.reports.show` | `Admin\ReportController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:reports` |
| GET | `/admin/audit-log` | `admin.audit.index` | `Admin\AuditLogController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:audit_logs` |
| GET | `/admin/settings` | `admin.settings.edit` | `Admin\SettingsController@edit` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:settings` |
| PUT | `/admin/settings` | `admin.settings.update` | `Admin\SettingsController@update` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:settings` |
| GET | `/admin/staff` | `admin.staff.index` | `Admin\StaffController@index` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |
| GET | `/admin/staff/create` | `admin.staff.create` | `Admin\StaffController@create` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |
| POST | `/admin/staff` | `admin.staff.store` | `Admin\StaffController@store` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |
| GET | `/admin/staff/{user}` | `admin.staff.show` | `Admin\StaffController@show` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |
| PUT | `/admin/staff/{user}/permissions` | `admin.staff.permissions` | `Admin\StaffController@permissions` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |
| POST | `/admin/staff/{user}/toggle` | `admin.staff.toggle` | `Admin\StaffController@toggle` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |
| POST | `/admin/staff/{user}/reset-password` | `admin.staff.reset-password` | `Admin\StaffController@resetPassword` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |
| POST | `/admin/staff/{user}/reset-two-factor` | `admin.staff.reset-two-factor` | `Admin\StaffController@resetTwoFactor` | `auth`, `active`, `password.changed`, `two-factor`, `role:owner_admin,admin,staff`, `permission:staff` |

## Named throttles

Defined in `AppServiceProvider::registerRateLimiters()`; values for the first group come from `config/buyingcore.php` (`rate_limits`).

| Throttle | Limit | Key |
|---|---|---|
| `login` | 30 per minute | IP (coarse guard; precise lockout is in `LoginThrottle`) |
| `register` | `register_per_hour` (10) | IP |
| `password-reset` | `password_reset_per_hour` (5) | e-mail hash + IP |
| `otp-verify` | `otp_verify_per_minute` (10) and 30 per minute per IP | session account + IP |
| `otp-resend` | `otp_resend_per_hour` (6) and 20 per hour per IP | session account + IP |
| `order-submit` | `order_submit_per_minute` (5) | user id (used for orders and enquiries) |
| `message-send` | `message_send_per_minute` (10) | user id |
| `tracking-lookup` | `tracking_lookup_per_minute` (20) | IP |
| `assistant` | `assistant.rate_limit_per_minute` and `assistant.rate_limit_per_day` | user id |
