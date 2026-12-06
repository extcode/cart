.. include:: ../../Includes.rst.txt

=================================================
Feature: #935 - Generate credit notes for refunds
=================================================

See `Issue 935 <https://github.com/extcode/cart/issues/935>`__

Description
===========

With the feature toggle ``cart.orderFulfillment`` enabled, each refund in the
order view of the backend module which is not ``failed`` has a button
"Generate credit note" (see :doc:`Feature-933-RefundsInTheBackendOrderView`):

*  The listener ``CreditNoteNumber`` of the ``NumberGeneratorEvent`` generates
   the credit note number of the refund, counted per cart page in the registry
   key ``lastCreditNote_<cart pid>``. A refund keeps its number once it has
   one, also a number entered by hand.
*  The ``GenerateDocumentEvent`` with the type ``creditNote`` lets a document
   extension like cart_pdf generate the PDF. It attaches the PDF to the refund
   with ``CreditNotePdfRepository::add()``, the refund has the new field
   ``credit_note_pdfs``. The latest PDF can be downloaded in the order view.
*  The order needs an invoice number, because the credit note references the
   invoice.
*  The order history gets an entry of the type ``credit_note``.

Documents which are not generated for the whole order have a subject, the new
interface ``Extcode\Cart\Domain\Order\Document\DocumentSubject``: the order
item, the document type, number, date and lines. A refund is the subject of
its credit note. ``NumberGeneratorEvent`` and ``GenerateDocumentEvent`` get the
subject as optional argument (``getDocumentSubject()``); without it they work
as before.

Impact
======

The database schema has to be updated.

Listeners of the ``GenerateDocumentEvent`` which do not know the type
``creditNote`` should ignore it. cart_pdf supports credit notes from the
version which renders them (`extcode/cart_pdf#79
<https://github.com/extcode/cart_pdf/issues/79>`__); older versions fail on
the button "Generate credit note".

.. index:: Backend, Database, PHP-API
