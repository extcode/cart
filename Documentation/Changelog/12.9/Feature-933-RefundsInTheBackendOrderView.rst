.. include:: ../../Includes.rst.txt

=================================================================
Feature: #933 - Show and create refunds in the backend order view
=================================================================

See `Issue 933 <https://github.com/extcode/cart/issues/933>`__

Description
===========

With the feature toggle ``cart.orderFulfillment`` enabled, the order view of
the backend module shows the refunds of the order (see
:doc:`Feature-931-CreateRefundsAndDeriveThePaymentStatus`): status, lines and
total, credit note number and date, transaction id, the cancellation or return
it belongs to, note and override reason. The status of a refund is changed
with its select; ``refunded`` and ``failed`` are final.

The button "New refund" opens a page to create a refund:

*  An overview of the ordered products with their ordered, canceled,
   returned and refunded counts and their value. The counts to refund are
   prefilled with everything canceled or returned which is not refunded yet,
   so usually one refund covers all of it. Changed counts update the
   suggestion.
*  The suggested lines as form. The amount of each line can be changed or the
   line removed, and a free line can be added, e.g. for goodwill or as
   negative amount for return costs. An unchanged amount keeps the suggested
   gross, net and tax; a changed amount gets the tax of the tax class of its
   line.
*  The paid amount, the amount refunded so far and the suggested amount.

A refund of exactly the counts of one accepted cancellation or return belongs
to it. If the refund is refused, e.g. because more counts would be refunded
than are returned, the page is shown again with the entered values and an
override reason can be entered. "Close" in the module header returns to the
order; the page has no reload button, a reload would submit the form again.

The amounts are entered net for orders of a net cart and gross otherwise; a
link switches between net and gross. The order item stores whether it was
ordered with a net cart in the new column ``net_cart``; orders placed before
are gross orders.

The select of the payment status does not offer ``partially_refunded`` and
``refunded`` anymore, they are derived from the refunds.

The credit note number is entered by hand. The refunds are not shown in the
frontend yet.

Impact
======

The database schema has to be updated. Without the feature toggle nothing
changes, except that new orders store whether they were ordered with a net
cart.

.. index:: Backend, Database
