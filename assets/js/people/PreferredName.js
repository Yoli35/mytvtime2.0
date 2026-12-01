export class PreferredName {
    syncFromSessionStorage() {
        const keys = [];
        for (let i = 0; i < sessionStorage.length; i++) {
            keys.push(sessionStorage.key(i));
        }

        for (const key of keys) {
            if (!key || !key.startsWith('preferred_name_')) {
                continue;
            }

            const peopleId = key.replace('preferred_name_', '');
            const preferredName = sessionStorage.getItem(key);
            if (preferredName === null) {
                continue;
            }

            const peopleCards = document.querySelectorAll('#cast-' + peopleId + ', #crew-' + peopleId);

            for (const peopleCard of peopleCards) {
                const photoDiv = peopleCard.querySelector('.photo');
                const name = peopleCard.querySelector('.name')?.textContent.trim();
                if (photoDiv && name) {
                    const title = photoDiv.getAttribute('data-title') || '';
                    const role = title.match(/ \(.*\)$/)?.[0] ?? '';
                    photoDiv.setAttribute('data-title', name + (preferredName ? ' - ' + preferredName : '') + role);
                }

                /* An empty value means the preferred name has been removed */
                if (!preferredName) {
                    peopleCard.querySelector('.preferred-name')?.remove();
                    continue;
                }

                let preferredNameDiv = peopleCard.querySelector('.preferred-name');
                if (!preferredNameDiv) {
                    preferredNameDiv = document.createElement('div');
                    preferredNameDiv.classList.add('preferred-name');
                    const nameDiv = peopleCard.querySelector('.name');
                    if (nameDiv) {
                        nameDiv.before(preferredNameDiv);
                    } else {
                        const infosDiv = peopleCard.querySelector('.infos');
                        infosDiv?.prepend(preferredNameDiv);
                    }
                }

                preferredNameDiv.textContent = preferredName;
                preferredNameDiv.classList.add('update');
                setTimeout(() => {
                    preferredNameDiv.classList.remove('update');
                }, 1000);
            }

            sessionStorage.removeItem(key);
        }
    }
}
