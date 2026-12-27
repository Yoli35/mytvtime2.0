import {ToolTips} from "ToolTips";

let self;

export class AdminSeriesUpdates {

    /** @typedef Update
     * @type {Object}
     * @property {string} field
     * @property {string} label
     * @property {string|null} valueBefore
     * @property {string|null} valueAfter
     * @property {string|null} previous
     * @property {string|null} since
     */

    constructor() {
        self = this;
        this.toolTip = new ToolTips();
        const globs = document.querySelector("#globs");
        this.globs = JSON.parse(globs.textContent);
        this.ids = this.globs['ids'];
        this.urls = this.globs['urls'];
        this.units = this.globs['units'];
        this.api_series_update_series = this.globs['api_series_update_series'];
        this.api_series_update_ids = this.globs['api_series_update_ids'];
        const svgs = document.querySelector("#svgs");
        this.rightArrow = svgs.querySelector("#right-arrow");
        this.init();
    }

    init() {
        window.addEventListener('visibilitychange', (e) => {
            if (document.visibilityState === 'visible') {
                fetch(self.api_series_update_ids)
                    .then(response => response.json())
                    .then(data => {
                        this.ids = data.ids;
                    });
            }
        });

        const updatesButton = document.querySelector("#admin-all-series-updates");
        const updateButton = document.querySelector("#admin-one-series-updates");
        const forceUpdateSwitch = document.querySelector("#admin-series-force-updates");
        const seriesOffsetInput = document.querySelector("#admin-series-offset-updates");
        const seriesLimitInput = document.querySelector("#admin-series-limit-updates");
        const seriesIdInput = document.querySelector("#admin-series-id-updates");
        const followingSeriesSwitch = document.querySelector("#admin-following-series-updates");
        const goToTopButton = document.querySelector('.go-to-top');
        const goToBottomButton = document.querySelector('.go-to-bottom');

        updatesButton.addEventListener("click", () => {
            const updateDiv1 = self.newUpdateDiv("updates header");
            self.newLine([{'className': 'header', 'label': 'Starting updates…'}], updateDiv1);
            self.disableButtons();

            self.forceUpdate = forceUpdateSwitch.checked;
            self.offset = seriesOffsetInput.value;
            self.limit = seriesLimitInput.value;
            self.following = false;
            if (self.offset < 0 || self.offset > self.ids.length) {
                self.newLine([{'className': 'error', 'label': 'Invalid offset / limit values…'}], updateDiv1);
                self.newLine([{'className': 'footer, aborted', 'label': 'Updates check aborted'}], updateDiv1);
                seriesOffsetInput.focus();
                self.enableButtons();
                return;
            }
            if (self.limit < 1 || self.offset + self.limit > self.ids.length) {
                seriesLimitInput.focus();
                self.enableButtons();
                return;
            }
            self.startDate = new Date();
            self.updates('all');
        });

        updateButton.addEventListener("click", () => {
            const updateDiv1 = self.newUpdateDiv("updates header");
            self.newLine([{'className': 'header', 'label': 'Starting updates...'}], updateDiv1);
            self.disableButtons();

            self.forceUpdate = forceUpdateSwitch.checked;
            self.offset = seriesOffsetInput.value;
            self.limit = seriesLimitInput.value;
            self.following = followingSeriesSwitch.checked;
            self.series = self.ids.find(item => item.id === parseInt(seriesIdInput.value));
            if (!self.series) {
                self.newLine([{'className': 'not-found', 'label': 'Series not found…'}], updateDiv1);
                self.newLine([{'className': 'footer, aborted', 'label': 'Updates check aborted'}], updateDiv1);
                seriesIdInput.focus();
                self.enableButtons();
                return;
            }
            self.startDate = new Date();
            self.updates('one');
        });

        goToBottomButton.addEventListener("click", () => {
            const updatesWrapperDiv = document.querySelector(".admin__series__updates__wrapper");
            const lastChild = updatesWrapperDiv.lastChild;
            lastChild.scrollIntoView({behavior: 'smooth', block: 'end'});
        });

        goToTopButton.addEventListener("click", () => {
            const updatesWrapperDiv = document.querySelector(".admin__series__updates__wrapper");
            const firstChild = updatesWrapperDiv.firstChild;
            firstChild.scrollIntoView({behavior: 'smooth', block: 'start'});
        })
    }

    disableButtons() {
        const buttons = document.querySelectorAll(".admin__button");
        buttons.forEach(button => {
            button.disabled = true;
        });
    }

    enableButtons() {
        const buttons = document.querySelectorAll(".admin__button");
        buttons.forEach(button => {
            button.disabled = false;
        });
    }

    updates(type) {
        const one = type === 'one';
        let offset = one ? 0 : self.offset;
        const limit = one ? 1 : self.limit;
        let arr = one ? [self.series] : self.ids.slice(offset, offset + limit);
        const count = arr.length;
        let blockStart = 100 * offset / count;
        let blockEnd = 100 * (offset + limit) / count;
        if (blockEnd > 100) blockEnd = 100;

        const data = {
            ids: arr,
            force: self.forceUpdate,
            units: self.units,
            blockStart: blockStart,
            blockEnd: blockEnd,
            following: self.following
        };

        fetch(self.api_series_update_series,
            {
                method: 'POST',
                body: JSON.stringify(data)
            }
        ).then(async function (response) {
            const data = await response.json();
            /*console.log({data});*/
            if (data.status === 'success') {
                data['results'].forEach(item => {
                    const hasUpdates = item['updates'].length > 0;
                    const updateDiv = self.newUpdateDiv(item.id);
                    const displayedLine = self.newLine([
                            {'className': self.kebabCase(item['check']), 'label': item['check']},
                            {'className': 'id', 'label': item['id']},
                            {'className': 'name', 'label': item['name']},
                            {'className': 'localized-name', 'label': item['localizedName']},
                            {'className': 'date', 'label': item['lastUpdate']}
                        ],
                        updateDiv, hasUpdates);
                    if (hasUpdates) {
                        const displayedUpdates = self.displayUpdates(item['updates'], updateDiv);
                        self.summariseUpdates(item.id, displayedLine, displayedUpdates);
                    }
                    self.displayInfos(data['progressInfos']);
                });
                if (data['results'].length + limit >= count) {
                    self.endDate = new Date();
                    const elapsed = (self.endDate.getTime() - self.startDate.getTime()) / 1000;
                    const updateDiv2 = self.newUpdateDiv("updates footer");
                    self.newLine([{'className': 'footer', 'label': 'Updates completed in ' + elapsed + ' seconds.'}], updateDiv2);
                    self.enableButtons();
                } else {
                    offset += limit;
                    self.updates();
                }
            }
            if (data['debug']) {
                console.log(data);
                const updateDiv2 = self.newUpdateDiv("updates footer");
                self.newLine([{'className': 'footer', 'label': 'Debug session ended. See console for details.'}], updateDiv2);
                self.enableButtons();
            }
            if (data['error']) {
                console.log(data['error']);
                const updateDiv2 = self.newUpdateDiv("updates footer");
                self.newLine([{'className': 'footer', 'label': 'Error, see console for details.'}], updateDiv2);
                self.enableButtons();
            }
        });
    }

    newUpdateDiv(id) {
        const updatesWrapperDiv = document.querySelector(".admin__series__updates__wrapper");
        const updateDiv = document.createElement('div');
        updateDiv.id = id;
        updateDiv.classList.add('admin__series__update');
        updatesWrapperDiv.appendChild(updateDiv);
        return updateDiv;
    }

    newSummaryDiv(id) {
        const summaryWrapperDiv = document.querySelector(".admin__series__updates__summary");
        const summaryDiv = document.createElement('div');
        summaryDiv.id = "summary-" + id;
        summaryDiv.classList.add('admin__series__update', 'row');
        summaryWrapperDiv.appendChild(summaryDiv);
        return summaryDiv;
    }

    newLine(arr, div, hasUpdates = false) {
        const lineDiv = document.createElement("div");
        lineDiv.classList.add("admin__series__updates__line");
        arr.forEach(item => {
            const itemDiv = document.createElement("div");
            // Si className contient une virgule, on la transforme en tableau
            if (item.className && item.className.includes(',')) {
                const classNames = item.className.split(',');
                classNames.forEach(className => {
                    itemDiv.classList.add(className.trim());
                });
            } else {
                itemDiv.classList.add(item.className);
            }
            itemDiv.appendChild(document.createTextNode(item.label));
            lineDiv.appendChild(itemDiv);
        })
        div.appendChild(lineDiv);
        div.scrollIntoView({behavior: 'instant', block: 'end'});

        return hasUpdates ? lineDiv.cloneNode(true) : null;
    }

    displayUpdates(updates, div) {
        const posterUrls = self.urls['posterUrl'];
        const backdropUrls = self.urls['backdropUrl'];
        const detailsDiv = document.createElement('div');
        detailsDiv.classList.add("admin__series__updates__details");

        /** @type Update item */
        updates.forEach((item) => {
            const detailDiv = document.createElement('div');
            detailDiv.classList.add("admin__series__updates__detail");
            const className = self.kebabCase(item.field);
            const fieldDiv = document.createElement("div");
            fieldDiv.classList.add("admin__update__field");
            fieldDiv.classList.add(className);
            const beforeDiv = document.createElement("div");
            beforeDiv.classList.add("admin__update__before");
            beforeDiv.classList.add(className);
            const rightArrowSvg = self.rightArrow.cloneNode(true);
            rightArrowSvg.removeAttribute("id");
            rightArrowSvg.classList.add("admin__update__arrow");
            const afterDiv = document.createElement("div");
            afterDiv.classList.add("admin__update__after");
            afterDiv.classList.add(className);
            switch (item.field) {
                case 'since':
                    fieldDiv.innerText = item.label;
                    beforeDiv.innerText = item.previous;
                    afterDiv.innerText = item.since;
                    break;
                case 'first_air_date':
                case 'name':
                case 'overview':
                case 'status':
                case 'number':
                case 'number_of_seasons':
                case 'number_of_episodes':
                    fieldDiv.innerText = item.label;
                    beforeDiv.innerText = item.valueBefore;
                    afterDiv.innerText = item.valueAfter;
                    break;
                case 'new_episodes':
                    fieldDiv.innerHTML = item.label;
                    beforeDiv.innerText = item.valueBefore;
                    afterDiv.innerText = item.valueAfter;
                    break;
                case 'poster_path':
                    fieldDiv.innerText = item.label;
                    let posterPath = item.valueBefore
                    beforeDiv.classList.add("poster");
                    if (posterPath) {
                        const img = document.createElement("img");
                        img.alt = "poster";
                        img.src = posterUrls['low'] + posterPath;
                        img.srcset = posterUrls['low'] + posterPath + " 185w, " + posterUrls['high'] + posterPath + " 700w";
                        beforeDiv.appendChild(img);
                    } else {
                        beforeDiv.innerText = 'No poster';
                    }

                    posterPath = item.valueAfter;
                    afterDiv.classList.add("poster");
                    if (posterPath) {
                        const img = document.createElement("img");
                        img.alt = "poster";
                        img.src = posterUrls['low'] + posterPath;
                        img.srcset = posterUrls['low'] + posterPath + " 185w, " + posterUrls['high'] + posterPath + " 700w";
                        afterDiv.appendChild(img);
                    } else {
                        afterDiv.innerText = 'No poster';
                    }
                    break;
                case 'backdrop_path':
                    fieldDiv.innerText = item.label;
                    let backdropPath = item.valueBefore
                    beforeDiv.classList.add("backdrop");
                    if (backdropPath) {
                        const img = document.createElement("img");
                        img.alt = "backdrop";
                        img.src = backdropUrls['low'] + backdropPath;
                        img.srcset = backdropUrls['low'] + backdropPath + " 300w, " + backdropUrls['high'] + backdropPath + " 1200w";
                        beforeDiv.appendChild(img);
                    } else {
                        beforeDiv.innerText = 'No poster';
                    }

                    backdropPath = item.valueAfter;
                    afterDiv.classList.add("backdrop");
                    if (backdropPath) {
                        const img = document.createElement("img");
                        img.alt = "backdrop";
                        img.src = backdropUrls['low'] + backdropPath;
                        img.srcset = backdropUrls['low'] + backdropPath + " 300w, " + backdropUrls['high'] + backdropPath + " 1200w";
                        afterDiv.appendChild(img);
                    } else {
                        afterDiv.innerText = 'No backdrop';
                    }
                    break;
                case 'series translations':
                case 'season':
                case 'season translations':
                    fieldDiv.innerText = item.label;
                    break;
            }
            detailDiv.append(fieldDiv);
            detailDiv.appendChild(beforeDiv);
            detailDiv.appendChild(rightArrowSvg);
            detailDiv.appendChild(afterDiv);
            detailsDiv.appendChild(detailDiv);
        });

        div.appendChild(detailsDiv);
        div.scrollIntoView({behavior: 'instant', block: 'end'});

        return detailsDiv.cloneNode(true);
    }

    summariseUpdates(id, lineDiv, updateDiv) {
        const updatesSummary = document.querySelector('.admin__series__updates__summary');
        const summaryDiv = self.newSummaryDiv(id);
        lineDiv.firstChild.remove();
        lineDiv.querySelector('.date').remove();
        summaryDiv.appendChild(lineDiv);
        updateDiv.firstChild.remove();
        summaryDiv.appendChild(updateDiv);
        updatesSummary.appendChild(summaryDiv);
        summaryDiv.scrollIntoView({behavior: 'instant', block: 'end'});
    }

    displayInfos(infos) {
        const infosDiv = document.getElementById('progress-infos');
        infosDiv.innerText = infos['progress'] + '%, ' + infos['endDate'] + ' (' + infos['duration'] + ')';
    }

    kebabCase(string) {
        return string
            .replace(/([a-z])([A-Z])/g, "$1-$2")
            .replace(/[\s_]+/g, '-')
            .toLowerCase();
    }
}