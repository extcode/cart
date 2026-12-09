.. include:: ../Includes.rst.txt

.. _decision-0001:

=========================
0001 Use decision records
=========================

:Status: accepted
:Date: 2026-12-09
:Decision-makers: Daniel Gohlke

Context and Problem Statement
=============================

The reasons for the design of cart are spread over issues, pull requests,
commit messages and the knowledge of the maintainer. Integrators and
contributors do not find them, and a decision is questioned or changed without
knowing why it was made.

Where are design decisions recorded, so that they can be found and understood
later?

Decision Drivers
================

* Integrators and contributors find the decisions without access to internal
  notes.
* A decision is versioned with the code and reviewed in the same pull request.
* Writing a record takes little effort.

Considered Options
==================

* Decision records in the documentation, written in reStructuredText
* Decision records as Markdown files in the repository
* Issues and discussions on GitHub
* No records, only the changelog and the commit messages

Decision Outcome
================

Chosen option: "Decision records in the documentation, written in
reStructuredText", because they are versioned with the code and rendered with
the documentation that integrators read anyway.

* Each decision gets its own record in :file:`Documentation/Decisions/`. The
  file name is the number and the title in upper camel case, e.g.
  :file:`0001-UseDecisionRecords.rst`, the label is ``decision-`` and the
  number, e.g. ``decision-0001``.
* The records are written in English and follow the structure of
  `MADR 4 <https://adr.github.io/madr/>`__: status, date, decision-makers,
  context and problem statement, decision drivers, considered options,
  decision outcome, consequences, pros and cons of the options and more
  information. Sections without content are left out.
* A record is not changed after it was accepted, except for typos and links.
  A changed decision gets a new record, the old record gets the status
  "superseded by" and the new record.
* Decisions made before this record are recorded afterwards with the date of
  the decision.

Consequences
============

* Good, because the reasons are found next to the documentation of the
  feature.
* Good, because a record is reviewed together with the change it explains.
* Bad, because the documentation is rendered per version: an older version
  shows the status of a record at its time and does not know the record which
  supersedes it.

Pros and Cons of the Options
============================

Decision records in the documentation, written in reStructuredText
------------------------------------------------------------------

* Good, because the documentation of cart is written in reStructuredText, as
  recommended by TYPO3, so there is one format and one toolchain.
* Good, because the records are rendered on docs.typo3.org and reference the
  other chapters of the documentation.
* Bad, because the template of MADR and tools for decision records expect
  Markdown.

Decision records as Markdown files in the repository
----------------------------------------------------

* Good, because the template of MADR and tools for decision records work as
  they are.
* Bad, because the records are not part of the rendered documentation.
* Bad, because the repository gets a second format for documentation.

Issues and discussions on GitHub
--------------------------------

* Good, because the discussion and the decision are in one place.
* Bad, because they are not versioned with the code and hard to find once
  they are closed.

No records, only the changelog and the commit messages
------------------------------------------------------

* Good, because it takes no effort.
* Bad, because the changelog says what changed, not why, and the commit
  messages are only found by those who search the history.

More Information
================

* `MADR <https://adr.github.io/madr/>`__
* `Issue #945 <https://github.com/extcode/cart/issues/945>`__
