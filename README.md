# BookingPro

Turn WooCommerce products into bookable products with date and time slot selection.

## Features

- Enable booking mode on any WooCommerce product
- Configurable booking duration (30min, 1hr, 2hr, full day)
- Available days selection (Mon-Sun)
- Customizable time slot windows
- Max bookings per slot to control capacity (0 = unlimited)
- Lead time setting to prevent last-minute bookings
- Booking window to limit how far in advance customers can book
- Disabled dates: block weekdays, specific dates, or date ranges (with yearly repeat), per product or globally
- Price rules: override the product price for bookings on matching weekdays, dates, or date ranges
- Live availability check when a date is picked on full-day products
- Clean date picker and time slot selector on product pages
- Booking details shown in cart, checkout, and order confirmation
- Admin bookings dashboard under WooCommerce menu
- Filter bookings by order status
- Compatible with WooCommerce HPOS (High-Performance Order Storage)
- One-click importer for WooCommerce Easy Booking (free + Pro)
- Fully responsive frontend

## Requirements

- WordPress 5.8+
- WooCommerce 6.0+
- PHP 7.4+

## Installation

1. Download or clone this repository into `wp-content/plugins/bookingpro/`
2. Activate the plugin in **Plugins > Installed Plugins**
3. WooCommerce must be active

## Usage

### Setting up a bookable product

1. Edit any WooCommerce product
2. Go to the **Booking** tab in the product data panel
3. Check **Enable Booking**
4. Configure duration, available days, time window, max bookings per slot, and lead time
5. Save the product

### Customer experience

Customers see a date picker and time slot selector on the product page. They pick a date, choose an available slot, and add to cart. Booking details are visible throughout checkout and on the order confirmation.

### Managing bookings

Go to **WooCommerce > Bookings** to view all bookings with order details, customer info, dates, time slots, and order status. Use the status filter to narrow results.

## Migrating from WooCommerce Easy Booking

BookingPro ships with an importer for sites running WooCommerce Easy Booking (free and/or Pro):

1. Keep Easy Booking active for now and activate BookingPro alongside it
2. Go to **WooCommerce > Easy Booking Import** and review the scan report
3. Click **Import from Easy Booking**

The importer copies, per product: bookable status, lead time (first available date), booking window (last available date), per-date stock (as max bookings per slot), disabled dates (weekday, date, and date-range rules, including yearly repeat), and Easy Booking Pro price rules. Existing bookings are copied onto their original order items so they appear in the BookingPro dashboard and count against availability. Global disabled dates are imported too.

Notes:

- Imported products are set to **Full day** booking mode (single date selection, no time slots), matching Easy Booking's behavior. You can switch any product to time slots afterwards.
- The importer never changes or deletes Easy Booking data, and it is safe to run more than once. Easy Booking remains a full rollback path until you delete it.
- After verifying a few products and bookings, deactivate and delete both Easy Booking plugins.

## Screenshots

_Coming soon_

## License

GPLv3 - see [LICENSE](LICENSE) for details.

## Author

[Shariar AL-Amin Bijoy](https://github.com/bijoyshariar)
