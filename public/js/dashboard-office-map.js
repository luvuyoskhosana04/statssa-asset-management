(function () {
    'use strict';

    function normalize(value) {
        return (value || '').normalize('NFD').toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    function provinceKey(value) {
        var key = normalize(value);
        if (key === 'kzn') return 'kwazulunatal';
        return key === 'orangefreestate' ? 'freestate' : key;
    }

    function locationGroups(locations, provinces, cities) {
        var locationsById = new Map(locations.filter(function (row) { return row.id != null; }).map(function (row) { return [row.id, row]; }));
        var provinceNames = new Map(provinces.map(function (name) { return [provinceKey(name), name]; }));
        var groups = locations.filter(function (row) { return row.id != null; }).map(function (row) {
            var chain = [];
            var seen = new Set();
            for (var parent = row; parent && !seen.has(parent.id); parent = locationsById.get(parent.parent_id)) {
                seen.add(parent.id);
                chain.push(parent);
            }
            function inherited(field) { return chain.find(function (place) { return place[field]?.trim(); })?.[field]; }
            var province = inherited('province');
            var place = {...row, city: inherited('city'), province: province, country: inherited('country')};
            var key = provinceKey(province) || officePoint(place, cities)?.province;
            var district = chain.find(function (location) { return location.kind === 'district'; });
            return {
                ...place,
                provinceLabel: provinceNames.get(key) || province || district?.province || '',
                districtId: district?.id,
                ancestry: chain.slice(1).reverse().map(function (location) { return location.label; })
            };
        });

        var districtsById = new Map(groups.filter(function (row) { return row.kind === 'district'; }).map(function (row) {
            return [row.id, {...row, count: 0}];
        }));
        groups.forEach(function (row) {
            var district = districtsById.get(row.districtId);
            if (district) district.count += row.count;
        });

        return {
            places: groups,
            rooms: groups.filter(function (row) { return row.kind === 'room' && row.count > 0; }),
            districts: [...districtsById.values()].filter(function (row) { return row.count > 0; })
        };
    }

    function officePoint(office, cities) {
        if (office.id == null || !office.city) return null;
        var country = normalize(office.country);
        if (country && !['za', 'zaf', 'southafrica'].includes(country)) return null;
        var province = provinceKey(office.province);
        var city = normalize(office.city);
        var matches = cities.filter(function (place) {
            return (!province || provinceKey(place[1]) === province) && place[0].some(function (name) { return normalize(name) === city; });
        });
        return matches.length === 1 && (country || province) ? {x: matches[0][2], y: matches[0][3], province: provinceKey(matches[0][1])} : null;
    }

    function placeMarker(anchor, markers, width, height, diameter) {
        var radius = diameter / 2 + 3;
        for (var ring = 0; ring <= Math.ceil(Math.hypot(width, height) / (diameter / 2)); ring++) {
            var steps = ring ? 16 : 1;
            for (var step = 0; step < steps; step++) {
                var angle = (step - 4) * Math.PI / 8;
                var distance = ring * diameter / 2;
                var x = anchor.x + distance * Math.cos(angle);
                var y = anchor.y + distance * Math.sin(angle);
                if (x < radius || x > width - radius || y < radius || y > height - radius) continue;
                if (markers.every(function (marker) { return Math.hypot(marker.x - x, marker.y - y) >= diameter + 4; })) return {x: x, y: y};
            }
        }
        return null;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {locationGroups: locationGroups, officePoint: officePoint, placeMarker: placeMarker};
        return;
    }

    function element(tag, className, text) {
        var item = document.createElement(tag);
        if (className) item.className = className;
        if (text !== undefined) item.textContent = text;
        return item;
    }

    function svgElement(tag, attributes) {
        var item = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attributes).forEach(function (entry) { item.setAttribute(entry[0], entry[1]); });
        return item;
    }

    function intersects(a, b) {
        return a.left < b.right + 4 && a.right + 4 > b.left && a.top < b.bottom + 4 && a.bottom + 4 > b.top;
    }

    function activeLocationUrl(assetUrl, id) {
        var destination = new URL(assetUrl, window.location.href);
        destination.searchParams.set('location_id', id);
        destination.searchParams.set('status_type', 'Active');
        return destination.href;
    }

    function locationBrowser(groups, copy, formatCount, locale, assetUrl, selectProvince) {
        var panel = element('div', 'office-location-browser');
        var filters = element('div', 'office-location-filters');
        var results = element('ul', 'office-location-results');
        var empty = element('p', 'help-block office-location-empty');
        empty.setAttribute('role', 'status');

        function control(caption, field, full) {
            var label = element('label', full ? 'office-location-wide' : '');
            field.setAttribute('data-no-field-ui', '');
            label.append(element('span', '', caption), field);
            filters.append(label);
            return field;
        }
        function option(field, value, label) {
            var item = element('option', '', label);
            item.value = value;
            field.append(item);
        }
        var search = control(copy.chart_room_search, element('input', 'form-control'), true);
        search.enterKeyHint = 'search';
        var province = control(copy.chart_location_province, element('select', 'form-control'));
        var district = control(copy.location_kind_district, element('select', 'form-control'));
        var view = control(copy.chart_location_view, element('select', 'form-control'), true);
        option(province, '', copy.chart_all_provinces);
        var provinceNames = new Set(groups.places.filter(function (row) { return row.count > 0; }).map(function (row) { return row.provinceLabel; }));
        [...provinceNames].filter(Boolean).sort(function (a, b) { return a.localeCompare(b, locale); }).forEach(function (name) {
            option(province, name, name);
        });
        option(view, 'rooms', copy.chart_location_room_view);
        option(view, 'districts', copy.chart_location_district_view);
        var alphabetic = function (a, b) { return a.label.localeCompare(b.label, locale) || a.id - b.id; };
        function inProvince(row) { return !province.value || row.provinceLabel === province.value; }

        function updateDistricts() {
            var current = district.value;
            district.replaceChildren();
            option(district, '', copy.chart_all_districts);
            groups.districts.filter(inProvince).sort(alphabetic).forEach(function (row) {
                option(district, row.id, row.label + ' (' + formatCount(row.count) + ')');
            });
            if ([...district.options].some(function (item) { return item.value === current; })) district.value = current;
            district.disabled = district.options.length === 1;
        }

        function draw() {
            var byRoom = view.value === 'rooms';
            search.closest('label').hidden = district.closest('label').hidden = !byRoom;
            var query = search.value.trim().toLocaleLowerCase(locale);
            var rows = (byRoom ? groups.rooms : groups.districts).filter(inProvince).filter(function (row) {
                return !byRoom || ((!district.value || String(row.districtId) === district.value)
                    && [row.label, row.provinceLabel, ...row.ancestry].some(function (name) { return name.toLocaleLowerCase(locale).includes(query); }));
            }).sort(alphabetic);

            results.replaceChildren();
            empty.hidden = rows.length > 0;
            empty.textContent = byRoom ? copy.chart_location_room_empty : copy.chart_location_district_empty;
            rows.forEach(function (row) {
                var item = element('li');
                var action = element(byRoom ? 'a' : 'button', 'office-location-result');
                if (byRoom) {
                    action.href = activeLocationUrl(assetUrl, row.id);
                    action.setAttribute('aria-label', copy.chart_view_room_assets.replace(':room', row.label) + ', ' + formatCount(row.count)
                        + (row.ancestry.length ? ', ' + row.ancestry.join(', ') : ''));
                } else {
                    action.type = 'button';
                    action.addEventListener('click', function () {
                        view.value = 'rooms';
                        search.value = '';
                        district.value = row.id;
                        draw();
                        search.focus();
                    });
                }
                var name = element('span', '', row.label);
                if (row.ancestry.length) name.append(element('small', '', row.ancestry.join(' › ')));
                action.append(name, element('strong', '', formatCount(row.count)));
                item.append(action);
                results.append(item);
            });
        }

        province.addEventListener('change', function () {
            selectProvince?.(province.value);
            updateDistricts();
            draw();
        });
        district.addEventListener('change', draw);
        search.addEventListener('input', function () { view.value = 'rooms'; draw(); });
        view.addEventListener('change', draw);
        panel.append(filters, results, empty);
        updateDistricts();
        draw();
        return panel;
    }

    var cleanups = new WeakMap();

    function render(body, offices, copy, locale, assetUrl) {
        cleanups.get(body)?.();
        body.classList.add('office-map');
        body.replaceChildren();
        if (!offices.length) {
            body.append(element('p', 'help-block', copy.chart_empty));
            return;
        }

        var data = window.StatsOfficeMapData;
        var groups = locationGroups(offices, Object.keys(data.provinces), data.cities);
        var numbers = new Intl.NumberFormat(locale);
        var compact = new Intl.NumberFormat(locale, {notation: 'compact', maximumFractionDigits: 1});
        var stage = element('div', 'office-map-stage');
        var map = svgElement('svg', {viewBox: '0 0 420 350', 'aria-hidden': 'true', focusable: 'false'});
        var provincePaths = new Map(Object.entries(data.provinces).map(function (entry) {
            var path = svgElement('path', {d: entry[1], 'fill-rule': 'evenodd', 'data-province': entry[0]});
            map.append(path);
            return [normalize(entry[0]), path];
        }));
        var hoveredProvince = null;
        var focusedProvince = null;
        var highlightedProvince = null;
        var leaders = svgElement('g', {class: 'office-map-leaders'});
        map.append(leaders);
        stage.append(map);
        var list = element('ul', 'office-map-list');
        var unplacedTitle = element('p', 'office-map-unmapped-title', copy.chart_offices_unmapped);
        var unplacedList = element('ul', 'office-map-list');
        var popup = element('div', 'office-map-popup');
        popup.id = 'office-map-details';
        popup.setAttribute('popover', 'manual');
        var officeName = element('strong', 'office-map-popup-name');
        var count = element('span', 'office-map-popup-count');
        var link = element('a', 'office-map-link', copy.chart_office_view_assets);
        popup.append(officeName, count, link);
        var visible = null;
        var visibleProvince = null;
        var pinned = false;
        var hideTimer;
        var restoringFocus = false;
        var events = new AbortController();
        var options = {signal: events.signal};

        function countLabel(office) {
            return (office.count === 1 ? copy.chart_office_one_asset : copy.chart_office_asset_count).replace(':count', numbers.format(office.count));
        }

        function close() {
            window.clearTimeout(hideTimer);
            if (!visible) return;
            visible.setAttribute('aria-expanded', 'false');
            popup.hidePopover();
            visible = null;
            visibleProvince = null;
            if (pinned) {
                hoveredProvince = null;
                focusedProvince = null;
            }
            pinned = false;
            refreshProvinceHighlight();
        }

        function positionPopup() {
            if (!visible) return;
            var anchor = visible.getBoundingClientRect();
            var frame = document.documentElement;
            var margin = 8;
            var header = document.querySelector('.main-header');
            var topEdge = header ? Math.max(margin, header.getBoundingClientRect().bottom + margin) : margin;
            if (anchor.bottom < topEdge || anchor.top > frame.clientHeight) {
                popup.style.visibility = 'hidden';
                return;
            }
            popup.style.visibility = '';
            var width = popup.offsetWidth;
            var height = popup.offsetHeight;
            var y = anchor.bottom + margin;
            if (y + height > frame.clientHeight - margin) y = anchor.top - height - margin;
            popup.style.left = Math.max(margin, Math.min(anchor.left + (anchor.width - width) / 2, frame.clientWidth - width - margin)) + 'px';
            popup.style.top = Math.max(topEdge, Math.min(y, frame.clientHeight - height - margin)) + 'px';
        }

        function show(trigger, office, province, persist) {
            window.clearTimeout(hideTimer);
            if (restoringFocus || (pinned && !persist)) return;
            if (trigger === visible) {
                pinned = pinned || persist;
                refreshProvinceHighlight();
                return;
            }
            close();
            visible = trigger;
            visibleProvince = province;
            pinned = persist;
            refreshProvinceHighlight();
            trigger.setAttribute('aria-expanded', 'true');
            officeName.textContent = office.label;
            count.textContent = countLabel(office);
            link.hidden = office.id == null;
            if (!link.hidden) {
                link.href = activeLocationUrl(assetUrl, office.id);
            }
            trigger.after(popup);
            popup.showPopover();
            positionPopup();
        }

        function scheduleClose() {
            window.clearTimeout(hideTimer);
            hideTimer = window.setTimeout(function () {
                if (!pinned && visible !== document.activeElement && !popup.contains(document.activeElement)) close();
            }, 160);
        }

        popup.addEventListener('pointerenter', function () { window.clearTimeout(hideTimer); });
        popup.addEventListener('pointerleave', scheduleClose);
        popup.addEventListener('focusout', function (event) { if (event.relatedTarget !== visible) scheduleClose(); });
        document.addEventListener('pointerdown', function (event) {
            if (visible && !visible.contains(event.target) && !popup.contains(event.target)) close();
        }, options);
        document.addEventListener('keydown', function (event) {
            if (!visible || event.key !== 'Escape') return;
            if (popup.contains(document.activeElement)) {
                restoringFocus = true;
                visible.focus();
                restoringFocus = false;
            }
            close();
        }, options);
        window.addEventListener('scroll', positionPopup, {capture: true, signal: events.signal});

        function refreshProvinceHighlight() {
            var province = pinned ? visibleProvince : hoveredProvince || focusedProvince;
            if (province === highlightedProvince) return;
            highlightedProvince?.classList.remove('is-highlighted');
            province?.classList.add('is-highlighted');
            highlightedProvince = province;
        }

        function buttonFor(office, type, point) {
            var button = element('button', type);
            var province = point ? provincePaths.get(point.province) : null;
            button.type = 'button';
            button.setAttribute('aria-label', office.label + ', ' + countLabel(office));
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-controls', popup.id);
            button.addEventListener('pointerenter', function (event) {
                if (event.pointerType === 'touch') return;
                hoveredProvince = province;
                refreshProvinceHighlight();
                show(button, office, province, false);
            });
            button.addEventListener('pointerleave', function () {
                hoveredProvince = null;
                refreshProvinceHighlight();
                scheduleClose();
            });
            button.addEventListener('focus', function () {
                focusedProvince = button.matches(':focus-visible') ? province : null;
                refreshProvinceHighlight();
                show(button, office, province, false);
            });
            button.addEventListener('blur', function () {
                focusedProvince = null;
                refreshProvinceHighlight();
                scheduleClose();
            });
            button.addEventListener('click', function () { show(button, office, province, true); });
            return button;
        }

        function listEntry(office, container, point) {
            var item = element('li');
            var button = buttonFor(office, 'office-map-list-button', point);
            button.append(element('span', '', office.label), element('strong', '', numbers.format(office.count)));
            item.append(button);
            container.append(item);
            return item;
        }

        var markers = [];
        offices.filter(function (row) { return !row.kind; }).sort(function (a, b) { return a.label.localeCompare(b.label, locale) || a.id - b.id; }).forEach(function (office) {
            var point = officePoint(office, data.cities);
            if (!point) {
                listEntry(office, unplacedList);
                return;
            }
            var marker = buttonFor(office, 'office-map-marker', point);
            var formatted = numbers.format(office.count);
            var label = element('span', 'office-map-label', office.label);
            var line = svgElement('line', {x1: point.x, y1: point.y});
            marker.append(element('span', 'office-map-number', formatted.length > 4 ? compact.format(office.count) : formatted), label);
            stage.append(marker);
            leaders.append(line);
            markers.push({point: point, button: marker, label: label, line: line, listItem: listEntry(office, list, point)});
        });

        var selectedProvince = null;
        var browser = locationBrowser(groups, copy, numbers.format, locale, assetUrl, function (name) {
            selectedProvince?.classList.remove('is-selected');
            selectedProvince = provincePaths.get(provinceKey(name));
            selectedProvince?.classList.add('is-selected');
        });
        body.append(browser, stage, list, unplacedTitle, unplacedList, popup);
        unplacedTitle.hidden = unplacedList.hidden = !unplacedList.children.length;

        function layoutMarkers() {
            var width = stage.clientWidth;
            var height = stage.clientHeight;
            if (!width || !height) return;
            var diameter = markers[0].button.offsetWidth;
            var bounds = stage.getBoundingClientRect();
            var placed = [];
            var labelRects = [];
            markers.forEach(function (marker) {
                marker.label.hidden = true;
                marker.button.hidden = false;
                var anchor = {x: marker.point.x / 420 * width, y: marker.point.y / 350 * height};
                var point = placeMarker(anchor, placed, width, height, diameter);
                marker.button.hidden = !point;
                marker.line.style.display = !point || (point.x === anchor.x && point.y === anchor.y) ? 'none' : '';
                if (!point) return;
                placed.push(point);
                marker.button.style.left = point.x + 'px';
                marker.button.style.top = point.y + 'px';
                marker.line.setAttribute('x2', point.x / width * 420);
                marker.line.setAttribute('y2', point.y / height * 350);
            });
            var buttons = markers.filter(function (marker) { return !marker.button.hidden; }).map(function (marker) { return marker.button.getBoundingClientRect(); });
            markers.forEach(function (marker) {
                if (!marker.button.hidden) {
                    marker.label.hidden = false;
                    marker.label.classList.remove('is-left');
                    function fits() {
                        var rect = marker.label.getBoundingClientRect();
                        if (rect.left < bounds.left || rect.right > bounds.right || buttons.concat(labelRects).some(function (other) { return intersects(rect, other); })) return false;
                        labelRects.push(rect);
                        return true;
                    }
                    if (!fits()) {
                        marker.label.classList.add('is-left');
                        marker.label.hidden = !fits();
                    }
                }
                marker.listItem.hidden = !marker.label.hidden;
            });
            list.hidden = markers.every(function (marker) { return marker.listItem.hidden; });
            if (visible && (visible.hidden || visible.closest('[hidden]'))) close();
            positionPopup();
        }

        var observer = new ResizeObserver(layoutMarkers);
        if (markers.length) {
            layoutMarkers();
            observer.observe(stage);
        } else {
            list.hidden = true;
        }
        cleanups.set(body, function () { close(); observer.disconnect(); events.abort(); });
    }

    function browse(locations, copy, locale, assetUrl) {
        var data = window.StatsOfficeMapData;
        var groups = locationGroups(locations, Object.keys(data.provinces), data.cities);
        return locationBrowser(groups, copy, new Intl.NumberFormat(locale).format, locale, assetUrl);
    }

    window.StatsOfficeMap = {render: render, browse: browse};
})();
