/**
 * The modals are Bootstrap ones, or native <dialog> elements in the shadcn theme.
 */
const isDialog = (modal) => modal instanceof HTMLDialogElement;

export const openModal = (modal) => {
    if (!isDialog(modal)) {
        bootstrap.Modal.getOrCreateInstance(modal).show();

        return;
    }

    if (!modal.open) {
        modal.showModal();
    }
};

export const closeModal = (modal) => {
    if (!isDialog(modal)) {
        bootstrap.Modal.getOrCreateInstance(modal).hide();

        return;
    }

    modal.close();
};

export const configureModals = () => {
    let pressedElement = null;

    document.addEventListener('pointerdown', (event) => {
        pressedElement = event.target;
    });

    document.addEventListener('click', (event) => {
        const dialog = event.target.closest('dialog[data-component="modal"]');
        if (!dialog) {
            return;
        }

        // a click on the backdrop targets the <dialog> itself, like the end of a text selection started inside it
        const isBackdropClick = event.target === dialog && pressedElement === dialog;

        if (isBackdropClick || event.target.closest('[data-component="modal-close"]')) {
            closeModal(dialog);
        }
    });
};
