import {FlashMessage} from "FlashMessage";

let self;

export class AdminSeriesDelete {

    constructor() {
        self = this;
        this.flashMessage = new FlashMessage();
        this.init();
    }

    init() {
        const deleteButton = document.querySelector("#admin-series-delete");
        const dialog = document.querySelector("#admin-series-delete-dialog");
        const form = dialog.querySelector("form");

        deleteButton.addEventListener("click", () => {
            dialog.showModal();
        });
        dialog.querySelector(".cancel").addEventListener("click", () => {
            dialog.close();
        });
        /* method="dialog" : la validation ferme la boîte de dialogue */
        form.addEventListener("submit", () => {
            deleteButton.setAttribute("disabled", "");
            self.delete(form, deleteButton);
        });
    }

    delete(form, deleteButton) {
        const data = {
            id: form.dataset.id,
            notify: form.elements.notify?.checked ?? false,
            reason: form.elements.reason?.value ?? ''
        };
        fetch('/api/admin/series/delete',
            {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            }
        )
            .then((response) => response.json())
            .then(data => {
                if (data.status === 'success') {
                    window.location.href = form.dataset.redirect;
                    return;
                }
                self.flashMessage.add('error', data.message ?? form.dataset.error);
                deleteButton.removeAttribute("disabled");
            })
            .catch((error) => {
                console.error('Error:', error);
                self.flashMessage.add('error', form.dataset.error);
                deleteButton.removeAttribute("disabled");
            });
    }
}
