.. include:: ../../Includes.rst.txt

==========================================================================
Feature: #963 - Allow additional validators for the fields of the checkout
==========================================================================

See `Issue #963 <https://github.com/extcode/cart/issues/963>`__

Description
===========

A field in ``plugin.tx_cart.settings.validation`` could only have one
validator. A mandatory email address could not be checked for its format, too.

Further validators can now be configured in ``additionalValidators``:

.. code-block:: typoscript

   plugin.tx_cart.settings.validation.billingAddress.fields.email {
       validator = NotEmpty
       additionalValidators {
           10.validator = EmailAddress
       }
   }

See :ref:`validating-and-hiding-fields`.

Impact
======

Existing configurations with only ``validator`` work as before.

.. index:: Frontend, TypoScript
