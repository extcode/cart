import {html} from 'lit';
import Modal from '@typo3/backend/modal.js';
import Severity from '@typo3/backend/severity.js';

/**
 * Changing a shipped shipment back, e.g. to open, corrects a mistake and
 * reduces the shipped count. The editor confirms it by entering the order
 * number in a modal, the controller checks it again.
 */
class ShipmentCorrection {
    constructor() {
        const table = document.querySelector('table.shipments[data-correction-confirmation]');
        if (table === null) {
            return;
        }

        const config = table.dataset;
        const shippedStatuses = config.shippedStatuses.split(',');
        const isCorrection = (fromStatus, toStatus) => shippedStatuses.includes(fromStatus)
            && !shippedStatuses.includes(toStatus)
            && toStatus !== 'canceled';

        table.querySelectorAll('form[name^="shipmentStatus-"]').forEach((form) => {
            const fromStatus = form.querySelector('[name="fromStatus"], [name$="[fromStatus]"]').value;
            const statusSelect = form.querySelector('select[name="status"], select[name$="[status]"]');
            const confirmationField = form.querySelector('[name="correctionConfirmation"], [name$="[correctionConfirmation]"]');

            form.addEventListener('submit', (event) => {
                if (!isCorrection(fromStatus, statusSelect.value) || confirmationField.value !== '') {
                    return;
                }
                event.preventDefault();
                this.openModal(config, () => {
                    confirmationField.value = config.correctionConfirmation;
                    form.submit();
                }, () => {
                    statusSelect.value = fromStatus;
                });
            });
        });
    }

    openModal(config, onConfirm, onCancel) {
        let enteredConfirmation = '';
        let isConfirmed = false;

        const modal = Modal.advanced({
            title: config.correctionTitle,
            severity: Severity.warning,
            content: html`
                <p>${config.correctionMessage}</p>
                <label class="form-label" for="shipment-correction-confirmation">${config.correctionLabel}</label>
                <input class="form-control" id="shipment-correction-confirmation" autocomplete="off"
                       @input=${(event) => {
                           enteredConfirmation = event.target.value;
                           event.target.classList.remove('is-invalid');
                       }}>
            `,
            buttons: [
                {
                    text: config.correctionCancel,
                    btnClass: 'btn-default',
                    name: 'cancel',
                    trigger: (event, modal) => modal.hideModal(),
                },
                {
                    text: config.correctionConfirm,
                    btnClass: 'btn-warning',
                    name: 'confirm',
                    trigger: (event, modal) => {
                        if (enteredConfirmation.trim() !== config.correctionConfirmation) {
                            modal.querySelector('#shipment-correction-confirmation')?.classList.add('is-invalid');
                            return;
                        }
                        isConfirmed = true;
                        modal.hideModal();
                        onConfirm();
                    },
                },
            ],
        });

        modal.addEventListener('typo3-modal-hidden', () => {
            if (!isConfirmed) {
                onCancel();
            }
        });
    }
}

export default new ShipmentCorrection();
