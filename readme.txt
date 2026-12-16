=== Wtyczkownia - Omnibus Price History for WooCommerce ===
Contributors: wtyczkownia
Tags: omnibus, lowest price, price history, sale price, 30 days
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

EU Omnibus Directive for WooCommerce: price history of every product and the lowest price from the 30 days before a reduction, next to the sale price.

== Description ==

Shops selling to consumers in the EU must show the lowest price from the 30 days before every announced price reduction (Omnibus Directive, in Poland the "najniższa cena z 30 dni" rule). This plugin saves every price change and shows the right price automatically.

**Why shops choose it**

* Works right after activation: current prices are saved in the background and every change from then on.
* Every variation has its own history and lowest price.
* Never makes up a price it does not know, and tells you where one is missing.
* The price history stays as your evidence, even when the plugin is removed.
* No external services and no account.

**For your customers**

* "Lowest price in the 30 days before the reduction: ..." next to every reduced price.
* On the product page, in the shop, categories, search, related products and product blocks, in the cart and at checkout.
* Every variation has its own lowest price. A sale price of one size is never put next to the lowest price of another.

**How it counts**

* It takes the lowest price the product was offered at in the 30 days before the current sale price started. The result does not change while the sale price stays the same, however long the sale lasts.
* When you lower the sale price again, it is the next reduction: it gets its own 30 days, with the previous sale price inside.
* Products offered for less than 30 days: the lowest price since they were introduced, with its own text.
* When no earlier price is known, the plugin does not make one up.

**For you**

* WooCommerce → Omnibus: all products with the price now, the lowest price and the start of the reduction.
* Full price history of every product and variation: from when, to when, price, where the change came from and who made it.
* A wrong price in the past, e.g. a typo? Tick "Wrong price" and it no longer counts. It stays in the history with the reason, the date and your name.
* Add earlier prices from before you installed the plugin.
* Records changes made in the product screen, quick and bulk edit, import, REST API, scheduled sales and by other plugins. A daily check finds the rest.

**Works with**

* Simple, external and variable products, block and classic themes, block and classic cart and checkout.
* Page builders: shortcode `[wtyczkownia_omnibus]`.
* Translation ready.

**PRO add-on** (available separately at wtyczkownia.pl): checking the reduction as you type the sale price, a list of sales that need fixing, the badge percentage and "You save" counted from the lowest price, public coupon codes, other currencies, a CSV report of the whole price history, a printable page per product and importing earlier prices from CSV.

**Documentation and guides**

* [Documentation](https://wtyczkownia.pl/en/plugins/omnibus-woocommerce/docs/) ([Polish](https://wtyczkownia.pl/wtyczki/omnibus-woocommerce/dokumentacja/))
* [The 30-day lowest price in WooCommerce: meeting the Omnibus rules](https://wtyczkownia.pl/en/blog/lowest-price-30-days-omnibus-woocommerce/)
* [Omnibus and sales: fines and the 8 most common shop mistakes](https://wtyczkownia.pl/en/blog/omnibus-sales-fines-common-mistakes/)

The plugin does not connect to any external service. It helps you comply but is not legal advice: you are responsible for your prices and promotions.

== Installation ==

1. Install and activate the plugin. The current prices of all products are saved in the background.
2. Check WooCommerce → Omnibus. If some products were already on sale, the list tells you to add their earlier price.
3. Optional: change the texts and places in WooCommerce → Omnibus → Settings.

== Frequently Asked Questions ==

= Does it follow the Polish rules for the 30-day lowest price? =

Yes, it follows art. 4 of the Polish act on price information: the lowest price from the 30 days before the reduction, and for products sold for less than 30 days the lowest price since they went on sale, each with its own text you can change.

= I have just installed it. Why is there no lowest price next to a product on sale? =

The sale started before the plugin was there, so the earlier price is not known. Open the product in WooCommerce → Omnibus and add it. If none of your products had another sale in the 30 days before, you can also choose "Show the regular price" in the settings.

= May I leave out any past price? =

Only wrong ones, e.g. a typo corrected right away. A price at which customers could really buy the product must count.

= Does it change the "-20%" badges of my theme? =

No. If your theme or another plugin shows a percentage, check what it is counted from: in the EU it should be the lowest price in the 30 days before the reduction, not the regular price.

= Does it work with discounts from coupons or dynamic pricing plugins? =

It uses the regular and sale prices saved in the product. Discounts counted only in the cart are not saved in the history.

= And other currencies? =

The history is kept in the main currency of your shop.

= Is the price history deleted with the plugin? =

No, unless you tick it in the settings: you may need it to prove your past prices.

== Screenshots ==

1. The lowest price on the product page.
2. The lowest price in the shop.
3. Price history of a product: what counts, what is left out and why.
4. All products with their lowest price.
5. Settings.

== Changelog ==

= 1.0.0 =
* First release.
