import {Map} from "Map";
import mapboxgl from "mapbox-gl";
import {ToolTips} from "ToolTips";

let self = null;

export class Location {

    constructor(type, data, fieldList) {
        self = this;
        this.mapDiv = document.querySelector('.map-controller');
        this.map = null;
        this.pickerMap = null;
        this.pickerMarker = null;
        this.lang = document.documentElement.lang;
        this.flashMessage = null;
        this.type = type;// 'poi'|'loc'
        this.imageCount = 0;
        this.translations = data.translations || {};
        this.filmingLocations = data.locations;
        this.pointsOfInterest = data.pointsOfInterest || {};
        this.emptyLocation = data.emptyLocation || {};
        this.imagePath = data.imagePath || '';
        this.seriesId = data.seriesId || null;
        this.seriesName = data.seriesName || '';
        this.urlAdd = this.seriesId ? '/api/location/add/' + this.seriesId : '/' + self.lang + '/admin/point-of-interest/add';
        this.urlDelete = this.seriesId ? '/api/location/delete' : '/' + self.lang + '/admin/point-of-interest/delete';
        this.fieldList = fieldList || [];

        this.openLocationPanel = this.openLocationPanel.bind(this);
        this.openLocationImagesPanel = this.openLocationImagesPanel.bind(this);

        this.init();
    }

    init() {
        /******************************************************************************
         * mapbox gl                                                                  *
         ******************************************************************************/
        if (this.mapDiv) this.map = new Map({cooperativeGesturesOption: false}, new ToolTips(), 'last');

        /******************************************************************************
         * Filming location / point of interest form                                  *
         ******************************************************************************/
        const addLocationButton = document.querySelector('.add-location-button');
        const addLocationDialog = document.querySelector('.side-panel.add-location-dialog');
        const addLocationForm = addLocationDialog.querySelector('form');
        const inputGoogleMapsUrl = addLocationForm.querySelector('input[name="google-map-url"]');
        const inputLatitude = addLocationForm.querySelector('input[name="latitude"]');
        const inputLongitude = addLocationForm.querySelector('input[name="longitude"]');
        const addLocationCancel = addLocationForm.querySelector('button[name="cancel"]');
        const addLocationSubmit = addLocationForm.querySelector('button[type="submit"]');
        const addLocationDelete = addLocationForm.querySelector('button[name="delete"]');
        const imageInputs = addLocationForm.querySelectorAll('input[type="url"]');
        const submitRow = addLocationForm.querySelector('.form-row.submit-row');
        const scrollDownToSubmitDiv = addLocationDialog.querySelector('.scroll-down-to-submit');
        const scrollDownToSubmitButton = scrollDownToSubmitDiv.querySelector('button');
        const editLocationImagesForm = document.querySelector('#edit-location-images-form');
        const addLocationImagesCancel = editLocationImagesForm.querySelector('button[type="button"]');
        const addLocationImagesSubmit = editLocationImagesForm.querySelector('button[type="submit"]');
        console.log({imageInputs});

        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                console.log(entry)
                if (entry.isIntersecting) {
                    scrollDownToSubmitDiv.style.display = 'none';
                } else {
                    scrollDownToSubmitDiv.style.display = 'flex';
                }
            });
        });
        observer.observe(submitRow);
        scrollDownToSubmitButton.addEventListener('click', function () {
            addLocationDialog.querySelector('.frame').scrollTo(0, submitRow.offsetTop);
        });

        if (this.mapDiv) {
            const mapViewValue = JSON.parse(this.mapDiv.getAttribute('data-symfony--ux-leaflet-map--map-view-value'));
            console.log({mapViewValue});

            const locationsDiv = document.querySelector('.locations');
            const imageDivs = locationsDiv.querySelectorAll('.series-location-image');
            let imageSrcLists = [];
            let currentImages = [];
            imageDivs.forEach(function (imageDiv, imageDivIndex) {
                if (!imageDiv.classList.contains('help-text')) {
                    const leftArrow = imageDiv.closest("li").querySelector('.tool-left');
                    const rightArrow = imageDiv.closest("li").querySelector('.tool-right');
                    const listDiv = imageDiv.querySelector('.image-list');
                    if (listDiv) {
                        const imageList = Array.from(listDiv.querySelectorAll('img'));
                        if (imageList.length > 1) {
                            imageSrcLists[imageDivIndex] = imageList.map(function (image) {
                                return {src: image.src};
                            });
                            const imageImg = imageDiv.querySelector('img');
                            currentImages[imageDivIndex] = 0;

                            leftArrow.addEventListener('click', function () {
                                const lastIndex = imageSrcLists[imageDivIndex].length - 1;
                                let i = currentImages[imageDivIndex];
                                i = i === 0 ? lastIndex : (i - 1);
                                currentImages[imageDivIndex] = i;
                                imageImg.src = imageSrcLists[imageDivIndex][i].src;
                            });
                            rightArrow.addEventListener('click', function () {
                                const lastIndex = imageSrcLists[imageDivIndex].length - 1;
                                let i = currentImages[imageDivIndex];
                                i = i === lastIndex ? 0 : (i + 1);
                                currentImages[imageDivIndex] = i;
                                imageImg.src = imageSrcLists[imageDivIndex][i].src;
                            });
                        }
                    } else {
                        leftArrow.style.display = 'none';
                        rightArrow.style.display = 'none';
                    }
                    const editButton = imageDiv.closest("li").querySelector('.tool-edit');
                    editButton.addEventListener('click', function () {
                        const locationId = this.getAttribute('data-loc-id');
                        const location = self.type === 'loc' ? self.filmingLocations.find(location => location.id === parseInt(locationId)) : self.pointsOfInterest.find(location => location.id === parseInt(locationId));
                        self.openLocationPanel('update', location, self.translations['Update']);
                    });
                    const editImagesButton = imageDiv.closest("li").querySelector('.tool-images');
                    editImagesButton?.addEventListener('click', function () {
                        const locationId = this.getAttribute('data-loc-id');
                        const location = self.filmingLocations.find(location => location.id === parseInt(locationId));
                        self.openLocationImagesPanel('update', location, self.translations['Update']);
                    });
                }
            });

            const poiCaptions = locationsDiv.querySelectorAll('.location.poi');
            poiCaptions.forEach(poiCaption => {
                poiCaption.addEventListener('click', () => {
                    const latitude = poiCaption.getAttribute('data-latitude');
                    const longitude = poiCaption.getAttribute('data-longitude');
                    self.map.map.flyTo({center: [longitude, latitude], duration: 5000, zoom: 12, curve: 2, easing: (n) => n, essential: true});
                });
            });
        }

        /*********************************************
         * Filtres sur la liste des pois             *
         * *******************************************/
        const filterByNameInput = document.getElementById('filter_by_name');
        const filterByCategorySelect = document.getElementById('filter_by_category');
        const filterByCountrySelect = document.getElementById('filter_by_country');

        if (filterByNameInput && filterByCategorySelect && filterByCountrySelect) {
            filterByNameInput.addEventListener('input', function () {
                const needle = filterByNameInput.value.toLowerCase();
                self.filterPoisListByName(needle, 'name');
                filterByCategorySelect.value = '';
                filterByCountrySelect.value = '';
            });
            [filterByCategorySelect, filterByCountrySelect].forEach(select => {
                select.addEventListener('change', function () {
                    const key = select.id.replace('filter_by_', '');
                    const value = select.value.toLowerCase();
                    self.filterPoisListByName(value, key);
                    filterByNameInput.value = '';
                    if (select === filterByCountrySelect)
                        filterByCategorySelect.value = '';
                    else
                        filterByCountrySelect.value = '';
                });
            });
        }

        addLocationButton.addEventListener('click', function () {
            self.openLocationPanel('create', self.emptyLocation, self.translations['Add']);
        });
        inputGoogleMapsUrl.addEventListener('paste', function (e) {
            const url = e.clipboardData.getData('text');
            const isGoogleMapsUrl = url.match(/https:\/\/www.google.com\/maps\//);
            let urlParts;
            if (isGoogleMapsUrl) {
                urlParts = url.split('@')[1].split(',');
            } else { // 48.8566,2.3522
                urlParts = url.split(',');
            }
            inputLatitude.value = parseFloat(urlParts[0].trim());
            inputLongitude.value = parseFloat(urlParts[1].trim());
            self.setPickerMarker(inputLatitude.value, inputLongitude.value, true);
        });
        addLocationCancel.addEventListener('click', function () {
            self.closeLocationPanel();
        });
        addLocationDelete.addEventListener('click', function () {
            const formData = new FormData();
            formData.append('id', addLocationForm.querySelector('input[name="crud-id"]').value);
            fetch(self.urlDelete,
                {
                    method: 'DELETE',
                    body: formData
                }
            ).then(async function (response) {
                const data = await response.json();
                console.log({data});
                if (response.ok) {
                    window.location.reload();
                } else {
                    self.flashMessage.add('error', data.message);
                }
                self.closeLocationPanel();
            });
        });
        addLocationSubmit.addEventListener('click', function (event) {
            event.preventDefault();

            const inputs = addLocationForm.querySelectorAll('input[required]');
            const crudTypeInput = addLocationForm.querySelector('input[name="crud-type"]');
            let emptyInput = false;
            if (crudTypeInput.value === 'create') {
                inputs.forEach(function (input) {
                    // la première image ("image-url") est requise, mais peut être remplacée par un fichier (image-file)
                    // en mode création
                    if (input.name === 'image-url') {
                        if (!input.value && !input.closest('.form-row').querySelector('input[name="image-files"]').files.length) {
                            input.nextElementSibling.textContent = self.translations['This field is required'];
                            emptyInput = true;
                        } else {
                            input.nextElementSibling.textContent = '';
                        }
                    } else {
                        if (!input.value) {
                            input.nextElementSibling.textContent = self.translations['This field is required'];
                            emptyInput = true;
                        } else {
                            input.nextElementSibling.textContent = '';
                        }
                    }
                });
            }
            if (!emptyInput) {
                const formData = self.getFormData(addLocationForm, self.fieldList);
                fetch(self.urlAdd,
                    {
                        method: 'POST',
                        body: formData
                    }
                ).then(async function (response) {
                    const data = await response.json();
                    console.log({data});
                    if (response.ok) {
                        window.location.reload();
                    } else {
                        self.flashMessage.add('error', data.message);
                    }
                    self.closeLocationPanel();
                });
            }
        });

        addLocationImagesCancel.addEventListener('click', function () {
            self.closeLocationImagesPanel();
        });
        addLocationImagesSubmit.addEventListener('click', function (event) {
            event.preventDefault();
            self.closeLocationImagesPanel();
        });

        imageInputs.forEach(function (imageInput) {
            // Les champs de type "url" peuvent être modifiés pour afficher une image
            imageInput.addEventListener('input', function () {
                let validValue = false;
                const path = this.value;
                const img = this.closest('.form-field').querySelector('img');
                // is it a valid url?
                const isUrl = path.match(/https?:\/\/.+\.(jpg|jpeg|png|gif|webp)/);
                if (isUrl) {
                    img.src = path;
                    validValue = true;
                }
                if (this.value.includes('~/')) { // for dev test
                    const filename = path.split('/').pop();
                    // is a valid filename?
                    const isFilename = filename.match(/.+\.jpg|jpeg|png|webp/);
                    if (isFilename) {
                        img.src = this.value.replace('~/', '/images/map/');
                        validValue = true;
                    }
                }
                if (!validValue) {
                    img.src = '';
                }
            });
            // Les champs de type "url" peuvent recevoir un fichier de type image par glisser-déposer
            imageInput.addEventListener('drop', function (e) {
                e.preventDefault();
                const file = e.dataTransfer.files[0];
                const img = this.closest('.form-field').querySelector('img');
                img.src = URL.createObjectURL(file);
                this.value = img.src;
                console.log({file});
                console.log(img.src)
                const blobPreviewDiv = this.closest('.form-field').querySelector('.blob-preview');
                const blobPreview = blobPreviewDiv.querySelector('img');
                previewFile(file, blobPreview);
            });
        });

        const imageFiles = addLocationForm.querySelector('input[name="image-files"]');
        imageFiles.addEventListener("change", updateImageDisplay);

        // Les images peuvent aussi être ajoutées par copier-coller, n'importe où dans le panneau
        addLocationDialog.addEventListener('paste', function (e) {
            const pastedFiles = Array.from(e.clipboardData?.files || []).filter(file => file.type.startsWith('image/'));
            if (!pastedFiles.length) return;
            e.preventDefault();

            const dataTransfer = new DataTransfer();
            Array.from(imageFiles.files).forEach(file => dataTransfer.items.add(file));
            pastedFiles.forEach(function (file, index) {
                // Les images collées s'appellent souvent toutes "image.png" : la vignette est retrouvée par son nom
                const extension = file.type.split('/')[1].replace('jpeg', 'jpg');
                const name = 'pasted-' + Date.now() + '-' + index + '.' + extension;
                dataTransfer.items.add(new File([file], name, {type: file.type}));
            });
            imageFiles.files = dataTransfer.files;
            imageFiles.dispatchEvent(new Event('change'));
        });

        function updateImageDisplay(e) {
            const input = e.target;
            const inputName = input.name;
            const preview = addLocationForm.querySelector('.preview-' + inputName);
            const existingList = preview.querySelector('ol');
            existingList?.remove();

            const curFiles = input.files;
            if (curFiles.length === 0) {
                const div = document.createElement("div");
                div.textContent = "No files currently selected for upload";
                preview.appendChild(div);
                return;
            }

            const list = document.createElement("ol");
            list.classList.add('images-map-list');
            preview.appendChild(list);

            let index = self.imageCount;
            for (const file of curFiles) {
                const listItem = document.createElement("li");
                if (validFileType(file)) {
                    const radio = document.createElement("input");
                    radio.id = "thumbnail-" + index;
                    radio.type = "radio";
                    radio.name = "thumbnail";
                    radio.value = file.name;
                    if (index === 0) radio.checked = true;
                    const label = document.createElement("label");
                    label.classList.add("thumbnail-choice");
                    label.setAttribute("for", "thumbnail-" + index);
                    const span = document.createElement("span");
                    span.textContent = file.name + " (" + returnFileSize(file.size) + ")";
                    const div = document.createElement("div");
                    div.classList.add('selected');
                    div.innerText = "Vignette";
                    const image = document.createElement("img");
                    image.src = URL.createObjectURL(file);
                    image.alt = image.title = file.name;

                    label.appendChild(span);
                    label.appendChild(div);
                    label.appendChild(image);

                    listItem.appendChild(radio);
                    listItem.appendChild(label);
                    index += 1;
                } else {
                    const div = document.createElement("div");
                    div.innerHTML = `${file.name}<span class="error">${self.translations['Not a valid file type. Update your selection']}.</span>`;
                    listItem.appendChild(div);
                }

                list.appendChild(listItem);
            }

        }

        // https://developer.mozilla.org/en-US/docs/Web/Media/Formats/Image_types
        const fileTypes = [
            /* "image/apng",*/
            /* "image/bmp",*/
            /* "image/gif",*/
            "image/jpeg",
            /* "image/pjpeg",*/
            "image/png",
            /* "image/svg+xml",*/
            /* "image/tiff",*/
            "image/webp",
            /* "image/x-icon",*/
            /*"image/heic",*/
        ];

        function validFileType(file) {
            return fileTypes.includes(file.type);
        }

        function returnFileSize(number) {
            if (number < 1e3) {
                return `${number} bytes`;
            } else if (number >= 1e3 && number < 1e6) {
                return `${(number / 1e3).toFixed(1)} KB`;
            } else {
                return `${(number / 1e6).toFixed(1)} MB`;
            }
        }

        function previewFile(file, preview) {
            const reader = new FileReader();

            reader.addEventListener("load", () => {
                preview.src = reader.result;
                console.log({reader});
            }, false);
            if (file) {
                reader.readAsDataURL(file);
            }
        }
    }

    filterPoisListByName(needle, key) {
        const poiListDiv = document.querySelector('.admin__points_of_interest .list__content');
        const poiDivs = poiListDiv.querySelectorAll('.list__item');
        if (needle.trim() === '') {
            poiDivs.forEach(poiDiv => {
                poiDiv.style.display = 'flex';
            });
            return;
        }
        poiDivs.forEach(poiDiv => {
            const straw = poiDiv.dataset[key].toLowerCase();
            poiDiv.style.display = straw.includes(needle) ? 'flex' : 'none';
        });
    }

    getFormData(form, list) {
        const formData = new FormData();
        list.forEach(function (field) {
            const fieldInput = form.querySelector('input[name="' + field + '"]');
            if (fieldInput) {
                formData.append(field, fieldInput.value);
            }
            const fieldSelect = form.querySelector('select[name="' + field + '"]');
            if (fieldSelect) {
                formData.append(field, fieldSelect.value);
            }
            const fieldTextarea = form.querySelector('textarea[name="' + field + '"]');
            if (fieldTextarea) {
                formData.append(field, fieldTextarea.value);
            }
        });

        /** @type {HTMLInputElement | null} */
        const imageFilesInput = form.querySelector('input[name="image-files"]');
        /** @type {HTMLInputElement | null} */
        const thumbnailInput = form.querySelector('input[type="radio"][name="thumbnail"]:checked');

        /** @type {File[]} */
        const files = imageFilesInput ? Array.from(imageFilesInput.files || []) : [];
        const thumbnailFile = thumbnailInput
            ? files.find(file => file.name === thumbnailInput.value)
            : null;

        if (thumbnailFile) {
            formData.append('thumbnail', thumbnailFile, thumbnailFile.name);
        }

        let index = 0;
        for (const file of files) {
            if (thumbnailFile && file.name === thumbnailFile.name) {
                continue;
            }

            formData.append(`additional-image-${index}`, file, file.name);
            index += 1;
        }

        return formData;
    }

    openLocationPanel(crud, location, buttonText) {
        const addLocationForm = document.querySelector('#add-location-form');
        const addLocationDialog = document.querySelector('.side-panel.add-location-dialog');
        const inputs = addLocationForm.querySelectorAll('input');
        const crudTypeInput = addLocationForm.querySelector('input[name="crud-type"]');
        const firstInput = addLocationForm.querySelector('input[required]');
        const titleInput = addLocationForm.querySelector('input[name="title"]') || addLocationForm.querySelector('input[name="name"]');
        const crudIdInput = addLocationForm.querySelector('input[name="crud-id"]');
        const episodeNumberInput = addLocationForm.querySelector('input[name="episode-number"]');
        const seasonNumberInput = addLocationForm.querySelector('input[name="season-number"]');
        const locationInput = addLocationForm.querySelector('input[name="location"]');
        const addressInput = addLocationForm.querySelector('input[name="address"]');
        const cityInput = addLocationForm.querySelector('input[name="city"]');
        const countrySelect = addLocationForm.querySelector('select[name="country"]');
        const descriptionTextarea = addLocationForm.querySelector('textarea[name="description"]');
        const latitudeInput = addLocationForm.querySelector('input[name="latitude"]');
        const longitudeInput = addLocationForm.querySelector('input[name="longitude"]');
        const radiusInput = addLocationForm.querySelector('input[name="radius"]');
        const sourceNameInput = addLocationForm.querySelector('input[name="source-name"]');
        const sourceUrlInput = addLocationForm.querySelector('input[name="source-url"]');
        const locationImages = addLocationForm.querySelector(".location-images");
        // const additionalImagesDiv = addLocationForm.querySelector('.additional-images');
        const submitButton = addLocationForm.querySelector('button[type="submit"]');
        const deleteButton = addLocationForm.querySelector('button[type="button"].danger');

        inputs.forEach(function (input) {
            // const name = input.getAttribute('name');
            // input.value = location[name] || '';
            if (input.getAttribute('type') !== 'hidden') {
                input.value = '';
            }
        });
        // Le champ "image-files" est vidé ci-dessus, il faut aussi retirer la prévisualisation des images
        const previewImageFiles = addLocationForm.querySelector('.preview-image-files');
        previewImageFiles.querySelectorAll(':scope > ol, :scope > div:not(.background)').forEach(element => element.remove());
        if (this.type === 'loc') {
            titleInput.value = location.title;
        }
        if (this.type === 'poi') {
            titleInput.value = location.name;
        }
        submitButton.textContent = buttonText;
        crudTypeInput.value = crud;

        if (crud === 'create') {
            if (this.type === 'loc') {
                crudIdInput.value = 0;
                episodeNumberInput.value = '0';
                seasonNumberInput.value = '0';
            }
            locationImages.style.display = 'none';
            this.imageCount = 0;
        } else {
            if (this.type === 'loc') {
                crudIdInput.value = location.id;
                episodeNumberInput.value = location.episode_number;
                seasonNumberInput.value = location.season_number;
                locationInput.value = location.location;
                latitudeInput.value = location.latitude;
                longitudeInput.value = location.longitude;
                radiusInput.value = location.radius;
                descriptionTextarea.value = location.description;
                sourceNameInput.value = location.source_name;
                sourceUrlInput.value = location.source_url;
                deleteButton.classList.remove('d-none');
            }
            if (self.type === 'poi') {
                // field list:
                // ['crud-type', 'crud-id', 'name', 'address', 'city', 'country', 'description', 'latitude', 'longitude', 'created_at']
                // [▼
                //   0 => array:15 [▼
                //  *  "id" => 1
                //  *  "name" => "King Power MahaNakhon"
                //  *  "address" => "114 Naradhiwas Rajanagarindra Rd, Si Lom, Bang Rak, Bangkok 10500, Thaïlande"
                //  *  "city" => "Bangkok"
                //     "origin_country" => "TH"
                //  *  "latitude" => 13.723454090038
                //  *  "longitude" => 100.52820079349
                //     "created_at" => "6 juin 2025 à 20:25"
                //     "updated_at" => "6 juin 2025 à 20:25"
                //     "still_path" => "/th-king-power-mahanakhon-1.webp"
                //     "added_by_user" => "iboy"
                //     "added_by_user_id" => 1
                //     "added_by_user_avatar" => "iboy-2025-02-26-12-47-12.webp"
                //     "images" => array:2 [▼
                //       0 => array:5 [▼
                //         "id" => 1
                //         "path" => "/th-king-power-mahanakhon-1.webp"
                //         "caption" => "Gratte-ciel de 77 étages à la façade réfléchissante avec chambres d'hôtel, magasins et terrasse panoramique à 314 mètres d'altitude."
                //         "created_at" => "2025-06-06 20:26:40"
                //         "point_of_interest_id" => 1
                //       ]
                //       1 => array:5 [▶]
                //     ]
                //     "categories" => array:1 [▼
                //       0 => array:4 [▼
                //         "point_of_interest_id" => 1
                //         "category_id" => 1
                //         "category_name" => "Buildings"
                //         "category_icon" => "mdi:office-building"
                //       ]
                //     ]
                //   ]
                crudIdInput.value = location.id;
                addressInput.value = location.address;
                cityInput.value = location.city;
                countrySelect.value = location.origin_country;
                descriptionTextarea.value = location.description;
                latitudeInput.value = location.latitude;
                longitudeInput.value = location.longitude;

            }
            locationImages.style.display = 'flex';

            addLocationDialog.classList.add('open');
            const wrapper = locationImages.querySelector('ol.wrapper');
            wrapper.innerHTML = '';

            let imageList = null;
            if (this.type === 'loc') {
                imageList = location.filmingLocationImages;
            }
            if (this.type === 'poi') {
                imageList = location.images;
            }
            imageList?.forEach(image => {
                const listItem = document.createElement("li");
                const radio = document.createElement("input");
                radio.id = "thumbnail-" + this.imageCount;
                radio.type = "radio";
                radio.name = "thumbnail";
                radio.value = 'existing-image-' + image.id;
                if (image.id === location.still_id) radio.checked = true;
                const label = document.createElement("label");
                label.classList.add("thumbnail-choice");
                label.setAttribute("for", "thumbnail-" + this.imageCount);
                const span = document.createElement("span");
                span.textContent = 'Image #' + (this.imageCount + 1);
                const div = document.createElement("div");
                div.classList.add('selected');
                div.innerText = "Vignette";
                const img = document.createElement("img");
                img.src = this.imagePath + image.path;
                img.alt = 'Image #' + (this.imageCount + 1);

                label.appendChild(span);
                label.appendChild(div);
                label.appendChild(img);

                listItem.appendChild(radio);
                listItem.appendChild(label);
                wrapper.appendChild(listItem);
                this.imageCount += 1;
            });
        }
        addLocationDialog.classList.add('open');
        firstInput.focus();
        firstInput.select();
        this.openPickerMap(latitudeInput.value, longitudeInput.value);
    }

    /******************************************************************************
     * Carte du formulaire : un clic copie "latitude, longitude" dans le          *
     * presse-papier et remplit les champs latitude et longitude                  *
     ******************************************************************************/
    openPickerMap(latitude, longitude) {
        const pickerDiv = document.querySelector('#location-picker-map');
        if (!pickerDiv) return;

        if (this.pickerMap) {
            this.pickerMap.resize();
            this.centerPickerMap(latitude, longitude);
            return;
        }

        fetch('/api/map/access')
            .then(res => res.json())
            .then(data => {
                mapboxgl.accessToken = data.token;
                this.pickerMap = new mapboxgl.Map({
                    container: pickerDiv,
                    bounds: this.getPickerBounds(),
                    fitBoundsOptions: {padding: 20}
                });
                this.pickerMap.addControl(new mapboxgl.NavigationControl());
                this.pickerMap.on('load', () => {
                    this.centerPickerMap(latitude, longitude);
                });
                this.pickerMap.on('click', (e) => {
                    const lat = e.lngLat.lat.toFixed(7);
                    const lng = e.lngLat.lng.toFixed(7);
                    const form = document.querySelector('#add-location-form');
                    form.querySelector('input[name="google-map-url"]').value = lat + ', ' + lng;
                    form.querySelector('input[name="latitude"]').value = lat;
                    form.querySelector('input[name="longitude"]').value = lng;
                    this.setPickerMarker(lat, lng, false);
                    navigator.clipboard?.writeText(lat + ', ' + lng);
                });
            });
    }

    centerPickerMap(latitude, longitude) {
        if (latitude && longitude) {
            this.setPickerMarker(latitude, longitude, true);
        } else {
            this.pickerMarker?.remove();
            this.pickerMarker = null;
            const bounds = this.getPickerBounds();
            if (bounds) this.pickerMap.fitBounds(bounds, {padding: 20, duration: 0});
        }
    }

    getPickerBounds() {
        // Pays d'origine de la série, à défaut les limites des lieux de tournage existants
        const pickerDiv = document.querySelector('#location-picker-map');
        const countryBounds = JSON.parse(pickerDiv.getAttribute('data-bounds') || 'null');
        if (countryBounds) return countryBounds;
        const globsMap = document.querySelector('#globs-map');
        return globsMap ? JSON.parse(globsMap.textContent).bounds || null : null;
    }

    setPickerMarker(latitude, longitude, center) {
        if (!this.pickerMap) return;
        const lngLat = [parseFloat(longitude), parseFloat(latitude)];
        if (isNaN(lngLat[0]) || isNaN(lngLat[1])) return;
        if (!this.pickerMarker) {
            this.pickerMarker = new mapboxgl.Marker({color: "#B46B18FF"}).setLngLat(lngLat).addTo(this.pickerMap);
        } else {
            this.pickerMarker.setLngLat(lngLat);
        }
        if (center) this.pickerMap.jumpTo({center: lngLat, zoom: 14});
    }

    closeLocationPanel() {
        const addLocationDialog = document.querySelector('.side-panel.add-location-dialog');
        const deleteButton = addLocationDialog.querySelector('button[type="button"].danger');
        deleteButton.classList.add('d-none');
        addLocationDialog.classList.remove('open');
    }

    openLocationImagesPanel(crud, location, buttonText) {
        const editLocationImagesForm = document.querySelector('#edit-location-images-form');
        const editLocationImagesDialog = document.querySelector('.side-panel.edit-location-images-dialog');
        const locationImages = editLocationImagesForm.querySelector(".location-images");
        const submitButton = editLocationImagesForm.querySelector('button[type="submit"]');

        submitButton.innerText = buttonText;

        const wrapper = locationImages.querySelector('.wrapper');
        while (wrapper.firstChild) {
            wrapper.firstChild.remove();
        }
        const additionalImagesArray = location.filmingLocationImages;
        for (const image of additionalImagesArray) {
            const img = document.createElement('img');
            const imageDiv = document.createElement('div');
            imageDiv.classList.add('image');
            img.src = '/images/map' + image.path;
            img.alt = image.title;
            imageDiv.appendChild(img);
            if (image.id === location.still_id) {
                const badge = document.createElement("div");
                badge.classList.add("still-badge");
                const asterisk = this.getSvg("asterisk");
                badge.appendChild(asterisk);
                imageDiv.appendChild(badge);
            }
            wrapper.appendChild(imageDiv);
        }
        editLocationImagesDialog.classList.add('open');
    }

    closeLocationImagesPanel() {
        const editLocationImagesDialog = document.querySelector('.side-panel.edit-location-images-dialog');
        editLocationImagesDialog.classList.remove('open');
    }

    getSvg(id) {
        const selector = 'svg[id="' + id + '"]';
        const clone = document.querySelector('#svgs').querySelector(selector).cloneNode(true);
        clone.removeAttribute('id');
        return clone;
    }
}