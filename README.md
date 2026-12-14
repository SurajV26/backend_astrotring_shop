# Astrotring Shop Backend

This Laravel backend powers the Astrotring React storefront and the admin panel. It stores customer, product, and order data and provides the APIs the storefront uses to shop, check out, and track deliveries.

## What it does

- Handles customer login, addresses, product listings, carts, and coupons.
- Processes cash on delivery and Razorpay payments, updates stock, and generates invoices and order emails.
- Lets admins manage products, orders, cancellations, returns, and affiliate activity.
- Connects to DTDC to book shipments, download labels, cancel bookings, and show delivery updates to customers.

Storefront API routes are in [routes/api.php](routes/api.php). Admin routes are in [routes/web.php](routes/web.php). Database and service settings are listed in [.env.example](.env.example).
