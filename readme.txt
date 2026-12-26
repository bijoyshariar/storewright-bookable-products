=== Storewright Bookable Products ===
Contributors: shariarbijoy
Tags: woocommerce, booking, appointments, time slots, bookable products
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn WooCommerce products into bookable products: customers pick a date and a time slot, and each slot has a limit on places.

== Description ==

Storewright Bookable Products adds a Booking tab to simple and variable WooCommerce products. Switch it on for a product and customers must choose a date and a time slot on the product page before they can add it to the cart. You decide how long a slot is, which days and hours you take bookings, and how many places each slot has.

It is meant for small, regular schedules: a class, a studio session, a consultation, a day hire. It is a small plugin, not a full reservation system. The list of what it does not do is further down, so you can decide before installing.

= Settings for each product =

* **Slot length**: 30 minutes, 1 hour, 2 hours or a full day.
* **Available days**: the days of the week you take bookings.
* **First slot starts and last slot ends**: the hours between which slots are offered.
* **Places per slot**: how many places can be sold for one slot. The quantity a customer buys is the number of places they take.
* **Notice needed**: how many days ahead a booking must be made.
* **Book up to**: how far ahead a customer can book.

= What customers see =

* A date field and the time slots of that date on the product page. Full slots are shown as fully booked. When a slot has more than one place, the number of places left is shown.
* The booking date and time slot in the cart, at checkout, on the order received page, in their account and in order emails.

= How places are protected =

* Every booking is checked on the server, not only in the browser. A date in the past, a day you are closed, a slot that does not exist or a slot that has already started is refused.
* The cart is checked again on the cart page, on the checkout page and when the order is placed.
* Places are taken at the moment the order is placed. If two customers try to buy the last place at the same time, the database lets only one of them through. The other customer is told the slot is full and no payment is taken.
* When an order is cancelled, refunded, failed, moved to the trash or deleted, its places become free again.

= For the store owner =

* The booking is saved on the order line item and shown on the order screen.
* WooCommerce > Bookings lists the places currently held by orders, with the date, time slot, product, number of places, customer and order. You can view upcoming, past or all bookings.
* Works with High-Performance Order Storage and with legacy order storage.
* Works with the block cart and checkout and with the classic shortcode cart and checkout.
* All dates and times use your site timezone from Settings > General.
* The plugin makes no requests to outside servers and does no tracking.

= What it does not do =

* No calendar view, and no way for customers to change or cancel a booking themselves.
* No closed dates or holidays: availability is set by day of the week only.
* No bookings across several days, no custom slot lengths, no breaks or gaps between slots.
* No staff or resource assignment, no reminder emails, no calendar sync.
* No price changes by date or time. The product price is used as it is.
* One schedule per product. On a variable product all variations share the same slots and places.
* It does not hold a place while the product is only in a cart. The place is taken when the order is placed.
* Orders created by hand in the admin do not create bookings.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate this plugin.
3. Edit a product, open the Booking tab in the Product data box and tick Enable booking.
4. Choose the slot length, days, hours and places per slot, then save the product.
5. Check Settings > General > Timezone. Slots are offered in that timezone.

== Frequently Asked Questions ==

= Which product types can be made bookable? =

Simple and variable products. On a variable product the booking settings belong to the product, so all variations share the same slots and places.

= When is a place taken? =

When the order is placed. A product sitting in a cart does not hold a place. If the slot fills up before the customer checks out, they are told on the cart and checkout pages and the order is not placed.

= What happens if two customers buy the last place at the same moment? =

Only one order gets it. Each place is a row in the plugin's own database table with a unique key, so the database itself refuses the second one. That customer sees a message asking them to choose another time, and their order is not sent for payment.

= Which order statuses hold a place? =

Pending payment, On hold, Processing and Completed. Cancelled, Refunded and Failed orders free their places, and so do orders moved to the trash or deleted. Developers can change the list with the `swbook_holding_statuses` filter.

= Does an unpaid order keep its place? =

Yes, until the order is cancelled. WooCommerce can cancel unpaid orders for you after a set time: see Hold stock (minutes) under WooCommerce > Settings > Products > Inventory.

= Does a partial refund free a place? =

No. To free the places of an order, cancel it or refund it in full. You can also lower the quantity of the line item or delete the line item on the order screen, and the places are freed when the order is saved.

= What happens if I bring back a cancelled order and the slot is now full? =

The order keeps its booking and the slot goes over its limit. A note is added to the order so you can see it and sort it out with the customer.

= Does it work with the block cart and checkout? =

Yes. The booking is shown in the block cart and checkout, and the same checks run when the order is placed. Block "Add to cart" buttons on shop pages link to the product page for bookable products, because the customer has to choose a date first.

= Does it work with my theme's product page? =

The date and slot fields are printed inside the standard WooCommerce add to cart form, using the `woocommerce_before_add_to_cart_button` hook. Themes and page builders that replace that form with their own, without that hook, will not show the fields. In that case the product cannot be added to the cart, because a booking date is required.

= I changed the slot length or hours. What happens to existing bookings? =

They keep the date and time they were made for. The plugin does not compare old bookings with the new slots, so check your upcoming bookings before you change the schedule of a product.

= Which timezone is used? =

The site timezone from Settings > General. "Today", the notice period and the slots that have already started are all worked out in that timezone.

= What is removed when I delete the plugin? =

The bookings table, the plugin's own option and the booking settings saved on products. The booking date and time saved on past orders are part of those orders and are left in place.

== Changelog ==

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
