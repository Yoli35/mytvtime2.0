import {Diaporama} from "Diaporama";
import {ToolTips} from "ToolTips";
/*import {TranslationsForms} from "TranslationsForms";*/

let self = null;

export class PeopleShow {
    constructor(globs) {
        self = this;
        this.lang = document.documentElement.lang;
        this.globs = globs || JSON.parse(document.querySelector(".global-data").textContent);

        this.app_series_get_overview = this.globs.app_series_get_overview;
        this.app_people_rating = this.globs.app_people_rating;
        this.app_people_follow = this.globs.app_people_follow;
        this.app_people_preferred_name = this.globs.app_people_preferred_name;
        this.imgUrl = this.globs.imgUrl;
        this.translations = this.globs.translations;
        this.toolTips = new ToolTips();
        this.diaporama = new Diaporama();
        this.start();
    }

    start() {
        const peopleCardMain = document.querySelector("main#people-card");
        if (!peopleCardMain) {
            return;
        }
        const rightColumnDiv = peopleCardMain.querySelector(".right-column");
        rightColumnDiv.style.borderColor = 'var(--orange)';
        const infos = peopleCardMain.querySelector(".credits").querySelectorAll(".info");
        infos.forEach(info => {
            info.addEventListener("click", this.showInfos);
        });
        document.addEventListener("click", this.hideInfos);
        this.initInfos();

        const personDiv = document.querySelector(".person");

        const imageList = personDiv.querySelector(".images");
        if (imageList) {
            const images = imageList.querySelectorAll("img");
            this.diaporama.start(images);
        }

        const knownForDiv = personDiv.querySelector(".known-for");
        if (knownForDiv) {
            const media = knownForDiv.querySelectorAll(".poster");
            media.forEach(m => {
                m.addEventListener("mouseenter", this.showPoster);
                m.addEventListener("mousemove", this.showPoster)
                m.addEventListener("mouseleave", this.hidePoster);
            });
            document.addEventListener("click", this.hidePoster);
        }

        const stars = document.querySelector(".rating.user").querySelectorAll(".star");
        stars.forEach(star => {
            star.addEventListener("click", this.rate);
        });

        this.initPreferredName();

        const followButton = personDiv.querySelector(".follow-button");
        if (followButton) {
            followButton.addEventListener("click", this.toggleFollow);
        }

        /******************************************************************************
         * Menu to add a localized name or an overview and additional overview        *
         ******************************************************************************/
        /*const id = document.querySelector(".person").getAttribute("data-id");
        new TranslationsForms(id, 'people', this.toolTips,this.translations);*/
    }

    toggleFollow(evt) {
        const button = evt.currentTarget;
        if (button.disabled) return;
        button.disabled = true;
        const id = button.closest(".person").getAttribute("data-id");
        fetch(self.app_people_follow, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id: id})
        })
            .then(response => response.json())
            .then(data => {
                if (!data.ok) return;
                button.classList.toggle("followed", data.followed);
                button.setAttribute("aria-pressed", data.followed ? "true" : "false");
                button.querySelector(".label").textContent = self.translations[data.followed ? "Following" : "Follow"];
            })
            .catch(err => console.error(err))
            .finally(() => button.disabled = false);
    }

    initInfos() {
        const popInfos = document.querySelector(".pop-infos");
        const close = popInfos.querySelector(".close");

        close.addEventListener("click", self.hideInfos);
    }

    showInfos(evt) {
        const popInfos = document.querySelector(".pop-infos");
        let wasOpen = false;
        if (popInfos.classList.contains("show")) {
            self.hideInfos(evt);
            wasOpen = true;
        }

        setTimeout(() => {
            const id = evt.target.closest(".info").getAttribute("data-id");
            const type = evt.target.closest(".info").getAttribute("data-type");
            const title = evt.target.closest(".info").getAttribute("data-title");
            const poster = evt.target.closest(".info").getAttribute("data-poster");
            const screenW = window.innerWidth;

            const x = evt.clientX, y = evt.clientY - 16;

            let img = document.createElement("img");
            if (poster.length) {
                img.setAttribute("src", self.imgUrl + poster);
            } else {
                img.setAttribute("src", '/images/default/no_poster_dark.png');
            }
            popInfos.querySelector(".poster").innerHTML = "";
            popInfos.querySelector(".poster").appendChild(img);
            popInfos.querySelector(".title").appendChild(document.createTextNode(title));
            popInfos.querySelector(".spinner").setAttribute("style", "display: block;");
            if (screenW >= 576)
                popInfos.setAttribute("style", "left: calc(" + x + "px - 16em); top: calc(" + y + "px - 10.85em);");
            popInfos.classList.add("show");
            setTimeout(() => {
                popInfos.classList.add("fade");
            }, 0);

            const xhr = new XMLHttpRequest();
            xhr.onload = function () {
                /** @type {{overview: string, media_type: string}} */
                let result = JSON.parse(this.response);

                popInfos.querySelector(".title").innerHTML = "";
                popInfos.querySelector(".overview").innerHTML = "";
                popInfos.querySelector(".title").appendChild(document.createTextNode(title + " (" + result.media_type + ")"));
                popInfos.querySelector(".overview").appendChild(document.createTextNode(result.overview));
                popInfos.querySelector(".spinner").setAttribute("style", "display: none;");
            }
            xhr.open("GET", self.app_series_get_overview + id + "?type=" + type);
            xhr.send();
        }, wasOpen ? 200 : 0);
    }

    hideInfos(evt) {
        const popInfos = document.querySelector(".pop-infos");
        if (popInfos && popInfos.classList.contains("fade")) {
            evt.preventDefault();
            popInfos.classList.remove("fade");
            setTimeout(() => {
                popInfos.classList.remove("show");
                popInfos.querySelector(".poster").innerHTML = "";
                popInfos.querySelector(".title").innerHTML = "";
                popInfos.querySelector(".overview").innerHTML = "";
            }, 150);
        }
    }

    showPoster(evt) {
        const poster = document.querySelector(".person").querySelector(".poster-hover");
        const pageHeight = window.innerHeight;
        const pageWidth = window.innerWidth;
        const top = evt.clientY + 16;
        const imageHeight = Math.min(.75 * pageHeight, pageHeight - top - 32);
        const imageWidth = imageHeight * 78 / 117;
        const posterHeight = imageHeight + 32;
        const posterWidth = imageWidth + 32;
        const left = Math.min(evt.clientX - 144, pageWidth - posterWidth - 32);

        poster.setAttribute("style", "left: " + left + "px; top: " + top + "px; height: " + posterHeight + "px; width: " + posterWidth + "px;");

        if (poster.classList.contains("show")) return;

        const img = poster.querySelector("img");
        const imgSrc = evt.currentTarget.querySelector("img").getAttribute("src");
        const title = evt.currentTarget.querySelector("img").getAttribute("alt");
        img.setAttribute("src", imgSrc);
        img.setAttribute("alt", title);
        poster.classList.add("show");
    }

    hidePoster() {
        const person = document.querySelector(".person");
        if (person) {
            const poster = person.querySelector(".poster-hover");
            if (poster) poster.classList.remove("show");
        }
    }

    rate(evt) {
        const star = evt.currentTarget;
        let rating = parseInt(star.getAttribute("data-rating"));
        const stars = document.querySelector(".rating.user").querySelectorAll(".star");
        const isCurrentRating = star.classList.contains("rate");
        stars.forEach(star => {
            star.classList.remove("active", "rate");
        });
        if (!isCurrentRating) {
            for (let i = 0; i < rating; i++) {
                stars[i].classList.add("active");
            }
            stars[rating - 1].classList.add("rate");
        } else {
            rating = 0;
        }
        const id = document.querySelector(".person").getAttribute("data-id");
        const data = {
            "id": id,
            "rating": rating
        };
        fetch(self.app_people_rating,
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(data => {
                /*console.log(data);*/
                const leftColumn = document.querySelector(".left-column");
                const ratingInfos = leftColumn.querySelector(".rating-infos");
                const newBlockDiv = document.createElement("div");
                newBlockDiv.classList.add("temp");
                newBlockDiv.innerHTML = data['block'];
                const newBlock = newBlockDiv.querySelector(".rating-infos");
                ratingInfos.innerHTML = newBlock.innerHTML;
                newBlockDiv.remove();
                const stars = leftColumn.querySelector(".rating.user").querySelectorAll(".star");
                stars.forEach(star => {
                    star.addEventListener("click", self.rate);
                });
                self.toolTips.init(ratingInfos);
            });
    }

    initPreferredName() {
        const preferredNameForm = document.querySelector(".preferred-name-infos form.preferred-name");
        if (!preferredNameForm) {
            return;
        }
        const radios = preferredNameForm.querySelectorAll('input[type="radio"]');
        const input = preferredNameForm.querySelector('input[name="new_name"]');
        const submitButton = preferredNameForm.querySelector('button[type="submit"]');
        const deleteButton = preferredNameForm.querySelector('button[name="delete"]');
        const currentName = preferredNameForm.querySelector('input[name="name"]').value.trim();

        const updateButtons = () => {
            const inputValue = input.value.trim();
            /* The text input is pre-filled with the current name: it only counts once it has been changed */
            const inputChanged = inputValue.length > 0 && inputValue !== currentName;
            radios.forEach(radio => {
                radio.disabled = inputChanged;
            });
            const checkedRadio = preferredNameForm.querySelector('input[type="radio"]:checked:not(:disabled)');
            const candidate = inputChanged ? inputValue : (checkedRadio ? checkedRadio.value.trim() : inputValue);
            submitButton.disabled = !candidate.length || candidate === currentName;
            deleteButton.disabled = !currentName.length;
        };

        radios.forEach(radio => {
            radio.addEventListener('change', updateButtons);
        });
        input.addEventListener('input', updateButtons);
        updateButtons();

        submitButton.addEventListener("click", this.preferredName);
        deleteButton.addEventListener("click", this.deletePreferredName);
    }

    preferredName(e) {
        e.preventDefault();
        const preferredNameForm = document.querySelector(".preferred-name-infos form.preferred-name");
        const id = preferredNameForm.querySelector("input[name=id]").value;
        const formData = new FormData(preferredNameForm);
        const data = {
            "id": id,
            "name": formData.get("also_known_as"),
            "new": formData.get("new_name")
        };
        self.sendPreferredName("/api/people/preferred-name/save", id, data, preferredNameForm);
    }

    deletePreferredName(e) {
        e.preventDefault();
        const preferredNameForm = document.querySelector(".preferred-name-infos form.preferred-name");
        const id = preferredNameForm.querySelector("input[name=id]").value;
        self.sendPreferredName("/api/people/preferred-name/delete", id, {"id": id}, preferredNameForm);
    }

    sendPreferredName(url, id, data, preferredNameForm) {
        data["csrf_token"] = preferredNameForm.querySelector("input[name=csrf_token]").value;
        preferredNameForm.querySelectorAll("button").forEach(button => button.disabled = true);
        fetch(url,
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(data => {
                if (!data.ok) {
                    self.restorePreferredNameButtons(preferredNameForm);
                    return;
                }
                const newValue = data['preferred-name'] ?? '';
                /* An empty value means the preferred name has been removed */
                sessionStorage.setItem('preferred_name_' + id, newValue);

                const leftColumn = document.querySelector(".left-column");
                const preferredNameInfos = leftColumn.querySelector(".preferred-name-infos");
                const newBlockDiv = document.createElement("div");
                newBlockDiv.innerHTML = data['block'];
                const newBlock = newBlockDiv.querySelector(".preferred-name-infos");
                preferredNameInfos.innerHTML = newBlock.innerHTML;

                /* The form has been replaced: listeners and button states must be set again */
                self.initPreferredName();
                self.toolTips.init(preferredNameInfos);

                /* Display the new preferred name in the h1 or div.people-name */
                const h1 = document.querySelector("div.people-name") || document.querySelector("h1");
                let preferredNameSpan = h1.querySelector("span.preferred-name");
                if (!newValue) {
                    preferredNameSpan?.remove();
                    return;
                }
                if (!preferredNameSpan) {
                    preferredNameSpan = document.createElement("span");
                    preferredNameSpan.classList.add("preferred-name");
                    h1.appendChild(preferredNameSpan);
                }
                preferredNameSpan.textContent = ' - ' + newValue;
            })
            .catch(() => self.restorePreferredNameButtons(preferredNameForm));
    }

    restorePreferredNameButtons(preferredNameForm) {
        /* Same form, listeners still attached: let them recompute the button states */
        preferredNameForm.querySelector('input[name="new_name"]').dispatchEvent(new Event('input'));
    }
}
