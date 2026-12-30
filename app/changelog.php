<?php
declare(strict_types=1);

/**
 * Application changelog.
 *
 * Each entry is an associative array with:
 *   version  — semver string; must match app_version in app/config.php for the
 *              "current" entry (the top of the list).
 *   date     — release date (YYYY-MM-DD) shown in the modal.
 *   title    — short headline describing the release.
 *   notes    — list of user-facing bullet points.
 *
 * Newest entries first.  When you bump app_version in app/config.php, add a
 * new entry here in the same commit so deployed users see the changes in the
 * header's release modal.
 */

return [
    [
        'version' => '1.42.0',
        'date'    => '2026-12-30',
        'title'   => 'Payroll report shows weeks never approved',
        'notes'   => [
            'The Payroll report now warns you when a finished pay week has hours but was never approved.  The warning covers every year, not only the one you picked.',
            'Those weeks are in the table too, marked Not approved, with their hours and an estimate where there is a rate.  Their estimates have a total of their own, apart from what was paid and what is approved but not marked paid.',
            'You can approve a week right there with its Approve button, and then mark it paid.  Click the week first if you want to look over its shifts on Time cards, where you can also re-open it until it is marked paid.',
            'A week with a shift still open has no Approve button.  Click it to open Time cards and set the clock-out time first.',
            'Download CSV includes these weeks, with Not approved in the Status column.',
        ],
    ],
    [
        'version' => '1.41.0',
        'date'    => '2026-12-29',
        'title'   => 'Payroll report',
        'notes'   => [
            'Reports has a new Payroll card.  Pick a year to see what each employee was paid for each pay week, with the hours, and totals for every week and every person.  Click a week to open it on Time cards.',
            'Weeks that are approved but not marked paid are highlighted, with an estimate from the hours and rate.  Estimates are totalled separately and never added to what was paid.',
            'You can mark a highlighted week paid right there with its Mark paid button, and the table updates.  As on Time cards, this cannot be undone.',
            'Download CSV gives you the same year as a spreadsheet, one line per employee per week.',
        ],
    ],
    [
        'version' => '1.40.0',
        'date'    => '2026-12-29',
        'title'   => 'Buying a label in Shippo fulfills the order',
        'notes'   => [
            'When you buy a label in Shippo, Cent Notes now marks that order fulfilled in Shopify within about five minutes.  It adds the tracking number, and Shopify sends the customer the usual shipping email.  Buy and print labels exactly as you do now; there is no need to fulfill the order by hand.',
            'If a label cannot be matched to an order, or its order is on hold, cancelled or already fulfilled with another tracking number, admins get one email saying what to do about it.',
            'Voiding a label does not undo this.  If its order was already fulfilled, the customer has been emailed the old tracking number.  After you buy the replacement label, change the tracking number on the order in Shopify yourself.',
            'If you buy a second label for an order that is already fulfilled, add its tracking number in Shopify yourself.  The email about it reminds you.',
            'If an order is still unfulfilled fifteen minutes after you bought its label, and no email has come about it, fulfill it by hand and let Keith know.',
            'Deploy: turn off Shippo\'s own setting that marks orders fulfilled in Shopify, then run sudo scripts/publish-artifacts.sh.',
        ],
    ],
    [
        'version' => '1.39.0',
        'date'    => '2026-12-25',
        'title'   => 'The order label says UPS or USPS',
        'notes'   => [
            'The order label now ends with the shipper, as in 10127 - 14 - UPS, so whoever packs knows which carrier the box goes to.',
            'The shipper comes from the name of the shipping method the customer chose at checkout.  When you add a USPS method in Shopify, put USPS in its name, or its orders will print no shipper.',
            'Orders placed with the old Flat Rate shipping print the same label as before, with no shipper.',
            'When a UPS order is going to a PO box, the print window says that UPS cannot deliver there and sets the label to USPS.  You can change it to UPS or None before printing.',
        ],
    ],
    [
        'version' => '1.38.0',
        'date'    => '2026-12-11',
        'title'   => 'Print draft bundles without making them active',
        'notes'   => [
            'On the Bundles page, Bundle Lookup now shows draft bundles along with the active ones, each marked Draft, so a sample bundle can be printed while it is still a draft.  Untick Include draft bundles to see only the active ones.',
            'Bundle Management has its own Include draft bundles box, unticked to start with.  Tick it to set up a draft bundle, attaching its components and marking it complete, without making it active in Shopify.',
            'Pressing Edit on a draft bundle in Bundle Lookup sends it back to Bundle Management, as with any bundle, and the page now ticks Include draft bundles there so it is easy to find.',
        ],
    ],
    [
        'version' => '1.37.0',
        'date'    => '2026-11-29',
        'title'   => 'Track the steps taken on a stalled shipment',
        'notes'   => [
            'On the Stalled Shipments report, each package now has three boxes under its tracking number: Service request, Missing mail and Claim made.  Ticking one saves it straight away, and it shows the date you ticked it.  Unticking asks you to confirm first.',
            'When two orders went out in one box, ticking a step on either row ticks it on both.',
            'A package with any step ticked stays on the list for 60 days, the time USPS allows for a claim.  Ticking Claim made greys out the row.',
            'The tracking number is now plain text, and one click selects all of it to copy.  The icon beside it opens the tracking page in a new window.',
            'The package count at the top counts a box once, however many orders went out in it.',
            'Deploy: run php scripts/migrate.php.',
        ],
    ],
    [
        'version' => '1.36.0',
        'date'    => '2026-11-26',
        'title'   => 'Bring product photos to one standard',
        'notes'   => [
            'Admins have a new Product photos page, in the menu under your name.  It puts each product\'s photos in the standard order: the bottle with the three sample bottles inset, then the samples picture, then the bottle on its own.',
            'To do lists the products that still have only their own photo and the samples picture, live ones first and drafts after.  Each shows its photo now beside the composite the page would make from it.  Select the ones that look right, or Select all on this page, and press Standardize selected.',
            'Keep the page open while it works.  It shows how many are done, and a product that fails says why on its tile and stays on To do, so pressing Standardize again picks up where it stopped.',
            'Needs a look has the rest, such as products already done by hand.  Accept as is keeps photo 1 and puts the samples picture second.  When photo 2 is a product\'s own copy of the samples picture, tick the box under it and accepting takes that copy off the product.  The page ticks the box itself when photo 2 matches the samples picture.',
            'Skip any product that looks wrong, giving a reason.  It waits on the Skipped tab until you unskip it.',
            'Nothing is deleted.  The photo a composite is made from stays as photo 3, and any other photos stay after it.  Bundles, and products still showing PHOTO COMING SOON, are not listed.',
            'Deploy: run php scripts/migrate.php.  In Shopify, add the write_products and write_files scopes to the app\'s configuration, release that as a new version and install it on the store, then visit /install.php as root.  Then run sudo scripts/publish-artifacts.sh on carmarthen for the larger upload limit.',
        ],
    ],
    [
        'version' => '1.35.0',
        'date'    => '2026-11-03',
        'title'   => 'Change the times of your own shifts',
        'notes'   => [
            'On the Schedule page, clicking one of your own shifts now lets you change its times as well as its day.  Pick the day, set From and To, and press Save.',
            'Your week can add up to the hours you normally work, or fewer.  To make one day longer, make another day in the same week shorter first.  The box shows the week\'s total as you type, and says how much to take off if it is over.',
            'The day still has to be in the same pay week, today or later, and not a day you already work.',
            'Back to regular puts the shift back on its own day at its regular times.',
            'The admins still get an email about every change, and it now says when the times changed.',
        ],
    ],
    [
        'version' => '1.34.0',
        'date'    => '2026-11-03',
        'title'   => 'See which packages are stuck in the mail',
        'notes'   => [
            'Reports has a new Stalled Shipments card.  It lists packages shipped in the last 30 days that tracking still does not show as delivered, oldest first.',
            'Set Not delivered after to how many days a package has to be on its way before it is listed (7 to start, up to 29), then press Load.',
            'Each package shows the order, the customer with a link to email them, the day it shipped and how many days ago that was, its tracking status, and the tracking number, which opens the tracking page.',
            'Under each status is when it last changed, such as since Oct 22, 2026 · 11 days.  Out for delivery since this morning is normal; out for delivery for three days is not.  A package can be scanned without its status changing, so In transit for a week means no new status for a week, not always no scans.',
            'A status in red, such as Label printed or Confirmed, means the carrier has not scanned the package yet.  The count at the top says how many there are.',
            'Packages with no tracking number, and orders that were cancelled or refunded in full, are not listed.',
        ],
    ],
    [
        'version' => '1.33.0',
        'date'    => '2026-10-19',
        'title'   => 'A weekly schedule in place of Availability',
        'notes'   => [
            'The Availability page is gone.  In its place is a new Schedule page, in the menu for everyone.',
            'Admins set each person\'s regular week at the bottom of the page: the days they work and their hours.  It repeats every week.',
            'Employees can click one of their own shifts, from today on, to move it to another day in the same pay week (it keeps its hours), take the day off, or put it back.  Every admin with an email address gets an email when they do.',
            'Admins can click any shift to change its day or times, give the day off, or put it back to regular.',
            'Everyone can see everyone\'s shifts.  Use Show to see just one person.',
            'Deploy: run php scripts/migrate.php.',
        ],
    ],
    [
        'version' => '1.32.0',
        'date'    => '2026-10-18',
        'title'   => 'Mark the days and times you can\'t work',
        'notes'   => [
            'There is a new Availability page in the menu for everyone.  Use it to mark the days or times you can\'t work: one day, a run of days, or every week on the days you choose.',
            'Each entry can be all day or between two times, with an optional note.  Click an entry to change or delete it.',
            'Admins see everybody\'s entries on one calendar, one colour per person, and can use Show to see just one person.  Admins can add and change entries for anyone shown there.',
            'On a phone, the month is shown as a list of the days that have something marked.',
            'Deploy: run php scripts/migrate.php.',
        ],
    ],
    [
        'version' => '1.31.0',
        'date'    => '2026-10-08',
        'title'   => 'Emails when a customer disputes a charge',
        'notes'   => [
            'Cent Notes now sends an email when a customer disputes a Shopify Payments charge with their bank, whether it starts as an inquiry or a chargeback.',
            'While Shopify is waiting for your evidence, the email is marked ACTION REQUIRED, shows the deadline and how many days are left, and is sent again every morning until you respond.',
            'You also get a plain email when a dispute changes: evidence under review, won, or lost.',
            'Each email links to the order in Shopify and in Cent Notes.  Disputes on PayPal orders are handled by PayPal and are not included.',
            'Deploy: run php scripts/migrate.php, add DISPUTE_ALERT_TO to env.ini, visit /install.php as root to approve the new disputes permission, then run sudo scripts/publish-artifacts.sh.',
        ],
    ],
    [
        'version' => '1.30.0',
        'date'    => '2026-09-28',
        'title'   => 'Time cards: no approving or paying a week while someone is still clocked in',
        'notes'   => [
            'On the Time cards page, Approve week is greyed out while a shift in that week has no clock-out yet.  Point at the button to see why.',
            'Set the clock-out first with that shift\'s Edit button, and Approve week works again.  This stops an approved week from locking someone out of clocking out.',
            'Mark paid is greyed out the same way for a week that was approved with a shift still open.  Re-open the week, set the clock-out, and approve it again before paying.',
            'Greyed-out buttons on this page now look greyed out, including Mark paid when no hourly rate is on file.',
        ],
    ],
    [
        'version' => '1.29.0',
        'date'    => '2026-09-28',
        'title'   => 'Restock a size in Shopify from the Out of Stock report',
        'notes'   => [
            'In the Out of Stock report, each size at zero is now a button.  Click it, enter how many you have now, and press Set in Shopify: Shopify\'s stock for that size is set to your number, without going to Shopify.',
            'After it is set, the row shows the new count in green, such as 10ml set to 12.',
            'If the stock was changed in Shopify after you loaded the report, Shopify refuses and nothing changes.  Click Load to see the latest before trying again.',
            'Deploy: visit /install.php as root and approve the new inventory permission in Shopify, then add SHOPIFY_LOCATION_ID to env.ini.  Until both are done the report works as before.',
        ],
    ],
    [
        'version' => '1.28.0',
        'date'    => '2026-09-28',
        'title'   => 'Print several copies of a product label at once',
        'notes'   => [
            'When you look up a product on the Products page to print its label, there is now a Copies box under Size.  Set it to the number of labels you want and press Print once.',
            'Copies starts at 1 each time you pick a product, and can go up to 20.',
            'If you print again without picking a different product, the same number of copies prints again.',
        ],
    ],
    [
        'version' => '1.27.0',
        'date'    => '2026-09-25',
        'title'   => 'See which products are out of stock',
        'notes'   => [
            'Reports has a new Out of Stock card.  It lists every active product that has at least one size at zero in Shopify, and which sizes those are.',
            'A product with every size at zero is marked Sold out, and those are listed first.  After them, products are listed by brand.',
            'Use the Size menu to see only the products out of one size, such as 10ml, and tick Sold out only to see just the sold-out ones.',
            'The stock shown is what Shopify last sent for each product, and Shopify sends it after every sale.  Click Load again to see the latest.',
            'Bundles, drafts and deleted products are not listed.',
        ],
    ],
    [
        'version' => '1.26.0',
        'date'    => '2026-09-24',
        'title'   => 'See which products have barely sold',
        'notes'   => [
            'Reports has a new Slow Sellers card.  It lists every active product that has sold 5ml or less in total, ever, including products that have never sold at all.',
            'Products that have never sold are listed first and marked Never sold, followed by the rest from least sold to most.',
            'Each product shows when it last sold and when it was added to the store, so a product added last week can be told apart from one that has sat for years.',
            'Tick Count bottles sold in bundles to also count bottles that sold inside a bundle.  That only works for bundles marked complete on the Bundles page.',
            'Bundles themselves, drafts and deleted products are not listed.',
        ],
    ],
    [
        'version' => '1.25.0',
        'date'    => '2026-09-15',
        'title'   => 'See when a customer has more than one order waiting',
        'notes'   => [
            'On the Orders list, an order whose customer has other orders waiting now shows a small "+1 open" tag beside its order number, or +2, +3 and so on.  Waiting means pending or printed, but not yet fulfilled.',
            'Click the tag to list those other orders underneath, with their total, items, status and order date.  Click it again to hide them.',
            'It counts every waiting order from the same email address, including ones on the other tab or further down the list.',
            'The orders listed underneath are there to look at only.  To print or change one, use its own row.',
            'After you print, archive or move an order, the tags and the orders listed underneath catch up the next time the page loads.',
        ],
    ],
    [
        'version' => '1.24.0',
        'date'    => '2026-09-14',
        'title'   => 'See how many bottles of each size sold',
        'notes'   => [
            'Reports has a new Bottles Sold card.  It shows how many 1ml, 5ml and 10ml bottles sold over the last 30 days, the last 90 days, the year to date, the trailing 12 months or all time.',
            'Choose Custom to pick your own From and To dates.  Both days are included in full, so From 1 August to 1 August covers the whole of 1 August.',
            'A bundle counts as the bottles inside it, so a bundle of eight samples adds eight bottles.  That only works for bundles marked complete on the Bundles page.',
            'When some bundles sold in the timeframe could not be counted, a yellow note under the figures says how many.  Active bundles it mentions can be set up on the Bundles page so they count; drafts and bundles no longer in the catalog cannot.',
            'Over long timeframes such as All time, a few bottles from older refunded orders may still be counted.',
        ],
    ],
    [
        'version' => '1.23.0',
        'date'    => '2026-09-10',
        'title'   => 'Printing tells you when the label printer is offline',
        'notes'   => [
            'Printing now checks the label printer before it starts.  If it cannot be reached you are told straight away, instead of watching a spinner while nothing happens.',
            'If the printer drops out partway through an order, the labels that were not sent are marked NOT SENT rather than being retried one slow label at a time.  A job that used to take several minutes to give up now stops in seconds, and the same labels come out either way.',
            'Labels marked NOT SENT come back pre-selected in the retry list, so you can print the rest in one click once the printer is back.',
            'Any changes you made to a label\'s title or brand are still saved, even for the labels that were not sent.',
        ],
    ],
    [
        'version' => '1.22.0',
        'date'    => '2026-09-08',
        'title'   => 'See which release notes you have not read yet',
        'notes'   => [
            'The bell in the top bar has always told you that something was new.  It now tells you which: every release you have not read is marked with a red New tag, and the number of them sits beside the "What\'s new" title.',
            'It works off the last time you opened the panel, so opening it clears the tags and the count.  They are there to catch you up once, the same as the dot on the bell.',
            'On a brand-new account nothing is tagged.  There is no earlier visit to compare against, so a first look gives you the notes without a wall of red.',
            'The panel now shows ten releases at a time, with a Show older button under the list for the rest.  Pressing it adds to what is already there rather than starting the list again, so you keep your place.',
            'If you are more than ten releases behind, every one you have not read is shown before the button appears.  Nothing marked New is ever hidden behind a press.',
        ],
    ],
    [
        'version' => '1.21.0',
        'date'    => '2026-08-27',
        'title'   => 'See which VIPs have already used the VIP10 postcard code',
        'notes'   => [
            'On the Orders list, a customer carrying a VIP badge now also shows a small crossed-out "VIP10 used" tag once they have placed an order with the VIP10 code.  It is there so the postcard does not go out a second time to somebody who has already redeemed it.',
            'The tag describes the customer, not the order in front of you.  It shows on every order that customer has -- including ones placed long before the code, and ones with nothing in the Code column -- because the question it answers is whether this person has already had it, not whether this particular order used it.',
            'Hover the tag for the reminder not to send the code again.  If they have used it on more than one order, it says how many.',
            'Only VIPs get the tag, since they are the only people the postcard goes to.  Somebody who drops off the nightly VIP list stops showing it, even though their old redemption is still on record.',
            'VIP 10 typed with a space at checkout counts as the same code, so a customer is not missed over a stray space.',
            'The tag is on the Orders list only.  The single order page and the header search results still show the VIP badge on its own.',
        ],
    ],
    [
        'version' => '1.20.0',
        'date'    => '2026-08-25',
        'title'   => 'Print a label for any product, without an order',
        'notes'   => [
            'There is a new Products page in the top menu.  Type a couple of letters of a perfume\'s name, pick it from the list that appears, choose 1ml, 5ml or 10ml, and print.  It is for the times a label is damaged or lost and you just need another one -- you no longer have to find the order it came from.',
            'The label starts out with the title and brand this product is normally printed with, and both are editable before you print.  As with the one-off Print button on an order, an edit is remembered as this product\'s new preferred wording unless you tick "Don\'t save edits".',
            'Size starts at 1ml, which is what the great majority of labels are, and each press of Print sends one label.  Press it twice for two.',
            'Bundles are deliberately left out of the search: a bundle has no ml size of its own, and its labels are still printed from the Bundles page.',
            'Anyone who can print labels from an order can use this -- the same people, no new permission to hand out.',
        ],
    ],
    [
        'version' => '1.19.0',
        'date'    => '2026-07-30',
        'title'   => 'See which discount code an order was placed with',
        'notes'   => [
            'The Orders list has a new Code column showing the discount code an order was placed with -- VIP10, NEWCUSTOMER5, whatever it happened to be.  Orders placed without a code leave the column empty, and the handful that used two codes show both.',
            'This is what makes a promotion measurable in the flow of work: VIP10 redemptions show up as the orders come through, rather than needing a report to be run.',
            'Only codes somebody actually typed in are shown.  Automatic discounts -- the kind Shopify applies on its own without a code being entered -- have no code to show, so those orders look the same here as undiscounted ones.  That is about half of all discounted orders, so read the column as "which code", not as "was this discounted".',
            'Existing orders get their codes filled in by the deploy step below, so the history is there straight away.  VIP10 itself has not been used yet, so what shows at first is older promotions -- that is expected rather than a fault.',
            'Deploy step: production needs `php scripts/migrate.php` for the new discount_codes column, and then `php scripts/backfill-discount-codes.php --apply` to fill it in for orders that already exist.',
        ],
    ],
    [
        'version' => '1.18.0',
        'date'    => '2026-07-30',
        'title'   => 'VIPs: a nightly top-fifty ranking, a report, and a badge on your orders',
        'notes'   => [
            'The app now works out a VIP list every night at 3:00 AM, just after the paid-orders sync so it counts the night\'s orders rather than yesterday\'s.  A customer earns a star for each of four measures they place in the top fifty of -- money spent and items bought, each counted over the trailing six months and over all time -- and the fifty highest star totals become that night\'s VIPs.',
            'Reports has a new VIPs card showing the current list: rank, customer, how many stars they hold and which ones, and the spend and item figures behind them for both windows.  It has its own Download CSV button, and like the other reports it is admin and root only.',
            'Orders now carry a VIP badge -- a dark VIP pill followed by four stars, filled in for the ones that customer holds.  It shows on the order list, on the single order page, and in the header search results, so you can see who you are dealing with without opening a report.  Hover a star to see which measure it stands for.',
            'Two things worth knowing about the list.  Every night is kept rather than overwritten, so a day is only ever scored once -- re-running it reports and stops instead of replacing that day\'s rows.  And customers who tie on all four measures are separated at random, so the last few places can differ from one night to the next even when nothing underneath has changed.  That is expected rather than a fault.',
            'Nobody is a VIP until the nightly job has run for the first time.  Until then no badge appears anywhere and the report says plainly that there is no list yet.',
            'Deploy step: production needs `php scripts/migrate.php` for the new vip_scores table and `sudo scripts/publish-artifacts.sh` to install the 3:00 AM cron entry.',
        ],
    ],
    [
        'version' => '1.17.0',
        'date'    => '2026-07-28',
        'title'   => 'Print several copies of a bundle at once',
        'notes'   => [
            'The bundle print modal has a new Copies box in the bottom left.  Set it to 3 and you get three full sets of labels -- three bundle name labels and three of each component -- in a single run, instead of reopening the modal for each one.',
            'The Qty column and the total label count update as you type, so you can see exactly how many labels are coming before you print.',
            'If some labels fail and you land on the retry screen, Copies is still editable.  A row is marked failed even when only one of its copies did not print, so turning Copies down to 1 before hitting Retry avoids reprinting the ones that came out fine.',
        ],
    ],
    [
        'version' => '1.16.0',
        'date'    => '2026-07-13',
        'title'   => 'Top Customers: rank by orders, and compare any window against all time',
        'notes'   => [
            'The Top Customers report now ranks five ways: total spent, total orders, total items, spend per order (average order value), and spend per item.',
            'The "spend per order" view only considers repeat customers -- those with at least two orders -- so it shows who reliably places large orders rather than who happened to place one big one.  "Spend per item" keeps its existing volume floor.',
            'When you pick a timeframe other than all time, a new column on the right shows each customer\'s lifetime figure for whatever you are ranking by.  Someone with 12 orders in the last year and 35 all time reads very differently from someone with 12 and 12, and now you can see which is which at a glance.',
            'The report now opens on the last 30 days instead of all time, so recent activity is what you see first.  The Download CSV button still matches whatever ranking and timeframe you have selected, lifetime column included.',
        ],
    ],
    [
        'version' => '1.15.0',
        'date'    => '2026-07-10',
        'title'   => 'Rank top customers by items or spend-per-item, over any timeframe',
        'notes'   => [
            'The Top Customers report can now rank three ways: total amount spent (the original), total number of items purchased, and average spend per item.  The "spend per item" view only considers customers who buy in real volume (the top ~40% by item count), so a single big one-off order does not float someone to the top.',
            'Each row now shows orders, items, total spent, and dollars-per-item together, and the column being used to rank is highlighted so it is clear what the list is sorted by.',
            'A timeframe picker lets you limit the ranking to a recent window -- all time, the last 30 or 90 days, year to date, or the trailing 12 months -- handy for finding who has been buying lately rather than ever.  The Download CSV button always matches whatever ranking and timeframe you have selected.',
        ],
    ],
    [
        'version' => '1.14.0',
        'date'    => '2026-07-10',
        'title'   => 'Top Customers report with mailing addresses',
        'notes'   => [
            'The Reports page has a new "Top Customers" section that lists your highest-spending customers along with their mailing addresses.  Choose how many to show (100 by default) and press Load to see the ranking on screen, or press Download CSV to save the whole list as a spreadsheet.',
            'Each row shows the customer\'s name, email, number of orders, total spent, and the mailing address from their most recent order -- everything you need to send them something in the mail.',
        ],
    ],
    [
        'version' => '1.13.0',
        'date'    => '2026-06-17',
        'title'   => 'Company contact details on the earnings statement',
        'notes'   => [
            'The printable earnings statement now shows the company phone number, website, and email beneath the title in the letterhead, so a printed or PDF copy carries our contact information.',
        ],
    ],
    [
        'version' => '1.12.0',
        'date'    => '2026-06-17',
        'title'   => 'Printable earnings statement for an employee',
        'notes'   => [
            'The Time cards page now has an "Earnings statement" button that appears once you pick an hourly employee.  It opens a clean, official-looking sheet of that employee\'s paid weeks for the year -- week ending, hours, pay rate, amount, and the date paid -- with a total at the bottom, ready to print or save as a PDF.',
            'Only weeks that have been marked paid are listed, and the dollar figures are exactly what was recorded as paid at the time -- so the statement always matches what was actually disbursed.  It only ever reflects pay tracked in the system; nothing from before is included.',
            'Defaults to the current year.  If an employee has paid weeks spanning more than one year, a year picker appears so you can print a statement for an earlier year.',
        ],
    ],
    [
        'version' => '1.11.0',
        'date'    => '2026-06-11',
        'title'   => 'Print labels for bundles that have gone to draft',
        'notes'   => [
            'Bundle Lookup can now show completed bundles whose Shopify product has been set to draft, so you can reprint labels for previous orders without having to reactivate a product you no longer carry.',
            'Draft bundles stay hidden by default.  Tick the new "Include draft bundles" checkbox above the lookup list to reveal them; each draft bundle is marked with a "Draft" badge.  The checkbox only appears when there is at least one completed draft bundle.',
        ],
    ],
    [
        'version' => '1.10.0',
        'date'    => '2026-06-02',
        'title'   => 'Items without an ML size default to 1ml when printing',
        'notes'   => [
            'When a line item has no ML size associated with it, label printing now treats it as a 1ml instead of leaving it blank.  Previously such an item hid its one-off Print button and would fail with an "Invalid or missing ML size" error if printed as part of a full order.',
            'This applies everywhere labels are printed: the full-order print modal, the one-off print button on the order detail and orders pages, and bundle component rows that have no ML variants (their ML dropdown now defaults to 1ml).',
        ],
    ],
    [
        'version' => '1.9.0',
        'date'    => '2026-05-28',
        'title'   => 'Product Profitability now breaks out fulfilled orders',
        'notes'   => [
            'Reports -> Product Profitability now shows two sets of figures side by side: "All Orders" (every paid order, as before) and "Fulfilled" (only orders that have shipped).  Both the summary pills at the top and the per-variant table now carry a matching Fulfilled column group.',
            'The difference between the two is, roughly, what has been sold but not yet decanted and shipped — useful for checking how much should still be left in a bottle against how much is already committed to pending orders.',
        ],
    ],
    [
        'version' => '1.8.0',
        'date'    => '2026-05-21',
        'title'   => 'Refunded and removed items no longer print',
        'notes'   => [
            'When an order is edited or refunded to remove line items, those items no longer appear on the order or its print labels.  Previously a line item removed shortly after an order came in could still be picked and printed days later -- the order tracked the originally ordered amounts rather than what was actually still owed.  Now the order always reflects the current quantities, and an item removed entirely drops off the order.',
            'A one-time correction was run against orders that had not yet shipped, so any already-affected pending order now shows the right items.  Orders that already shipped are left exactly as they were.',
        ],
    ],
    [
        'version' => '1.7.0',
        'date'    => '2026-05-12',
        'title'   => 'Masquerade as another user (root only)',
        'notes'   => [
            'Users page: root users now see a Masquerade button on every active user row (except their own).  Clicking it switches your session to that user — for the duration of the masquerade you have exactly that user\'s permissions, no more and no less.  Useful for reproducing what an employee is seeing without asking them to share their password.',
            'While masquerading, the header user button shows the masqueraded user\'s name followed by "(your-original-username)" so it\'s always visible at a glance.  The user menu gains a "Log out as <username>" link that reverts you to your original session.  Everything else looks completely normal.',
            'Nested masquerades are blocked — stop the current one first.  If the original (root) account is deactivated or stripped of root mid-masquerade, the whole session is torn down on the next request rather than silently dropping you into a role you didn\'t choose.',
        ],
    ],
    [
        'version' => '1.6.0',
        'date'    => '2026-05-12',
        'title'   => 'Hourly rates and payroll tracking',
        'notes'   => [
            'Users page (admin and root): the Edit user modal now has a "Paid hourly" checkbox.  When on, a new Rates button on the row opens a modal for managing that user\'s rate history.  Each rate row records a dollar amount and an effective date range; either side of the range can be left blank for "no lower bound" / "still in effect".',
            'Rate effective dates are constrained to pay-week-start days.  The date picker only allows the configured weekday (e.g. Saturday); any direct-typed date snaps back to the pay week containing it.  Overlapping ranges are rejected with a message that names the pay weeks in conflict.',
            'Time cards page: when viewing an approved week for an hourly user, a new "Pay" cell shows the dollar amount earned (total hours × the rate in effect that week) and a Mark paid button records the payment.  Marking paid stores the amount along with who marked it and when, and locks the week from being re-opened.',
            'Paid weeks render as a green approval bar with the paid-by / paid-at info instead of the amber "approved" bar.  Hourly users with no rate on file for the viewed week see a clear warning and the Mark paid button is disabled until the rate is set.',
            'Time cards employee dropdown is now display-name-only (with [inactive] suffix where applicable), and the page pane is widened to match Orders / Reports / Users.',
            'Deploy step: production needs `php scripts/migrate.php` for the new hourly_rates table and the paid_at / paid_by / amount_paid columns on timecard_approvals.',
        ],
    ],
    [
        'version' => '1.5.1',
        'date'    => '2026-05-12',
        'title'   => 'Responsive header for narrower screens',
        'notes'   => [
            'Below 1200px wide, the top-nav links (Orders, Reports, Charts, Bundles, Clock, Time cards) collapse into a hamburger menu next to the brand.  Search, the release bell, and the user menu stay where they were.',
            'Below 700px wide, the header wraps into three rows — brand + hamburger, then the search bar full-width, then the bell + user menu — instead of hiding the user menu like before.  All text and spacing also shrink slightly at this size to reduce awkward wrapping on tight layouts.',
            'The non-production environment badge (e.g. "STAGING") now floats in the lower-left corner of the page instead of sitting in the middle of the header, so it no longer competes with the nav links for space.',
        ],
    ],
    [
        'version' => '1.5.0',
        'date'    => '2026-05-11',
        'title'   => 'Time clock and weekly time cards',
        'notes'   => [
            'New Clock page (in the nav for everyone) — Clock In / Clock Out, current shift state, this-week total, and a list of shifts in the current pay-period week.  Designed to be usable from a phone.',
            'New Time cards page (admin and root) — pick an employee and a pay-period week, view their shifts, edit or delete any punch, add a missing one, and approve the week.  Approving locks the week from further edits until an admin re-opens it.',
            'Pay-period week start is configurable via PAY_WEEK_START in env.ini.  Supports "sun" (default), "mon", and "sat".',
            'Stale-shift safety: if you forgot to clock out from a previous day, the Clock page locks you out of clock-out and tells you to ask your manager — they fix the actual time on the Time cards page instead of you guessing.',
            'Header search ("Search orders…") is now only visible to Data Entry and up, since Basic Employees don\'t have any access to orders to begin with.',
            'Deploy step: production needs `php scripts/migrate.php` to add the time_punches and timecard_approvals tables, and PAY_WEEK_START set to "sat" in env.ini for the Saturday → Friday pay cadence.',
        ],
    ],
    [
        'version' => '1.4.0',
        'date'    => '2026-05-11',
        'title'   => 'Role-based access',
        'notes'   => [
            'Every account now has a role.  Four levels, lowest to highest: Basic Employee (no app access yet — placeholder for the upcoming clock-in/out feature), Data Entry (Orders + Bundles), Admin (+ Reports, Charts, and user management), Root (+ Shopify install / re-auth).',
            'Bootstrap: the existing "root" account is now Root, "admin" is Admin, and any other existing user starts as Basic Employee.  Adjust roles on the Users page as needed.',
            'Nav links hide automatically when the signed-in user can\'t use them — Basic Employees see only Profile and Sign out in the menu.',
            'On the Users page, the Edit / Reset password / Deactivate buttons are disabled for any user whose role is higher than yours, and the role selector only offers roles at or below your own.  You can edit your own name and email but not your own role.',
            'Tightened: Shopify install / re-auth is now Root-only.  If you previously visited /install.php as the admin account, sign in as root for that flow.',
        ],
    ],
    [
        'version' => '1.3.0',
        'date'    => '2026-05-11',
        'title'   => 'Real login, profile editing, and user management',
        'notes'   => [
            'Signing in now uses a proper login form at /login.php instead of the browser\'s HTTP Basic prompt.  Sessions are cookie-based and end when you close the browser; click your name in the header to sign out.',
            'Forgot your password?  Use the link on the sign-in page — if your account has an email address on file, you\'ll receive a one-hour, single-use reset link.',
            'New Profile page (header → your name → Profile) lets you update your display name and email, and change your password without going through the reset flow.',
            'New Users page (header → your name → Users) lets you create new accounts and deactivate ones that no longer need access.  Deactivated accounts are blocked from signing in immediately, not just at session expiry.',
            'Bootstrap step: existing accounts have no email yet — sign in with your current password and visit Profile to add one before the forgot-password flow can reach you.',
            'Deploy step: production needs `composer install --no-dev` once after pulling, plus SMTP credentials in env.ini for outgoing reset emails.',
        ],
    ],
    [
        'version' => '1.2.1',
        'date'    => '2026-05-11',
        'title'   => 'Fix: API endpoints failing with duplicate getDb() declaration',
        'notes'   => [
            'Fixed a fatal error on every /api/* endpoint introduced in 1.2.0, where db.php was loaded twice and PHP refused to redeclare getDb().',
            'All includes of db.php and auth.php now use require_once so the files cannot be loaded more than once per request.',
            'Routed the print and order-detail modal fetches through apiUrl() so they work for users whose Basic Auth password contains "@".',
        ],
    ],
    [
        'version' => '1.2.0',
        'date'    => '2026-05-11',
        'title'   => 'Release notifications and per-user accounts',
        'notes'   => [
            'New bell icon in the header shows a red dot when a release you haven\'t seen yet is available.',
            'Clicking the bell opens a modal with the full changelog and marks the latest version as seen for your account.',
            'Logins are now backed by a users table in the database instead of a single shared credential in env.ini.',
            'Each user has a name and a JSON preferences blob (currently tracking the last release version seen).',
            'Run scripts/add-user.php to interactively create additional accounts.',
        ],
    ],
    [
        'version' => '1.1.0',
        'date'    => '2026-05-11',
        'title'   => 'Product profitability: ml sold',
        'notes'   => [
            'Added an "ML Sold" column to the Product Profitability report so volume can be compared alongside revenue and margin.',
        ],
    ],
    [
        'version' => '1.0.0',
        'date'    => '2026-04-23',
        'title'   => 'Initial release',
        'notes'   => [
            'Shopify orders ingested in real time via signed webhooks and stored locally in SQLite.',
            'Orders page with status filters (pending, printed, fulfilled, archived), pagination, and expandable line items.',
            'Header search modal (Ctrl/Cmd+K) for fast lookup by order number, customer name, or email.',
            'Per-order detail page with print-label workflow, including one-off labels, reprints, and ML-size variants.',
            'Print jobs delivered over SSH to a configurable label-printer host, with retry and network-error handling.',
            'Bundles management: curate which products make up a bundle, mark complete/reopen, and print a simplified two-line bundle label.',
            'Local product catalog kept in sync with Shopify, including preferred title/brand overrides for label printing.',
            'Reports section with Product Profitability and revenue-by-ml breakdowns.',
            'Charts section including Orders Per Day with fulfillment overlay and toggleable burn-rate line.',
            'Storefront password-protection toggle script for putting the shop behind a password.',
            'Non-production APP_ENV banner in the header so staging/dev deployments are visually distinct.',
        ],
    ],
];
