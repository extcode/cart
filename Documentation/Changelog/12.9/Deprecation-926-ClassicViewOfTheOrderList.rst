.. include:: ../../Includes.rst.txt

=============================================================
Deprecation: #926 - Classic view of the order list as default
=============================================================

See `Issue 926 <https://github.com/extcode/cart/issues/926>`__

Description
===========

The order list of the backend module has a compact view, see
:doc:`Feature-926-CompactViewOfTheOrderList`. The classic view stays the
default, because integrators may have overridden its template
``Backend/Order/Order/List`` and its partial ``Backend/Order/List/Item``.

Impact
======

With cart 13.0 the compact view becomes the default. Editors who chose a view
in the "View" menu of the module header keep it.

Affected Installations
======================

All installations which override the template ``Backend/Order/Order/List`` or
the partial ``Backend/Order/List/Item`` of the backend module.

Migration
=========

Override the template ``Backend/Order/Order/ListCompact`` and the partial
``Backend/Order/List/CompactItem`` as well, or let the editors choose the
classic view.

.. index:: Backend
