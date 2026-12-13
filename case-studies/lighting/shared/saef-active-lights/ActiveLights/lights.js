/* Compact production renderer and disconnected preview share these bytes. */
(() => {
    'use strict';
    function describeProgress(progress, model) {
        if (!progress || !Array.isArray(model.items)) return '';
        const names = new Map(model.items.map(item => [item.key, String(item.label).replace(/\u00ad/g, '')]));
        const labels = { confirmed: 'Bestätigt', open: 'Offen', failed: 'Fehlgeschlagen' };
        return Object.entries(labels).map(([state, label]) => {
            const keys = progress[state];
            if (!Array.isArray(keys) || keys.length > 64) return '';
            const targets = keys.filter(key => names.has(key)).map(key => names.get(key));
            return targets.length ? `${label}: ${targets.join(', ')}` : '';
        }).filter(Boolean).join(' · ');
    }
    const resultText = {
        off_observed: 'AUS zurückgemeldet.',
        unconfirmed: 'Auftrag übergeben, AUS noch nicht bestätigt.',
        partial_failure: 'Nicht vollständig ausgeschaltet.',
        busy: 'Ein anderer Ausschaltauftrag läuft.',
        disabled: 'Bedienung nicht freigegeben.',
        configuration_changed: 'Zuordnung geändert. Aktuellen Stand prüfen.',
        binding_changed: 'ControlLight-Zuordnung geändert. Auftrag gesperrt.',
        incomplete_scope: 'Ausschalten ist noch nicht für alle Leuchten vorbereitet.',
        interrupted: 'Auftrag unterbrochen. Zustand prüfen; keine automatische Wiederholung.',
        queued: 'Ausschaltauftrag wird bearbeitet.',
        not_allowed: 'Aktion nicht freigegeben.'
    };
    function describe(item, now) {
        let on = 0, unknown = 0;
        for (const member of item.members) {
            const stale = member.maxAgeSeconds > 0 && now - member.freshAt > member.maxAgeSeconds;
            if (member.quality !== 'known' || stale) unknown++;
            else if (member.state === true) on++;
        }
        return { on, unknown };
    }
    function supplyDescription(item) {
        const value = item.members[0]?.supplyState;
        const supply = value === true ? 'EIN' : value === false ? 'AUS' : 'unbekannt';
        return 'Versorgung: ' + supply + ' (gemeldet). Lichtzustand derzeit nicht bestätigt. Nur Versorgung AUS anfordern.';
    }
    function mount(root, initialModel, send) {
        let model = initialModel;
        let receivedAt = performance.now();
        let pending = null;
        let pendingKey = null;
        let pendingTimer = null;
        let failedKey = null;
        let message = '';
        function awaitReceipt(key) {
            clearTimeout(pendingTimer);
            pendingTimer = setTimeout(() => {
                pending = null;
                failedKey = key;
                message = 'Keine Auftragsrückmeldung. Zustand und Verbindung prüfen.';
                render();
            }, 45000);
        }
        function requestOff(key) {
            if (pending) return;
            const requestID = 'r-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
            pending = requestID;
            pendingKey = key;
            failedKey = null;
            message = 'Ausschaltauftrag wird bearbeitet.';
            render();
            awaitReceipt(key);
            try { send({ key, revision: model.revision, requestID }); }
            catch (_) {
                clearTimeout(pendingTimer);
                pending = null;
                failedKey = key;
                message = 'Auftrag konnte nicht übergeben werden.';
                render();
            }
        }
        function button(label, key, state, disabled, description, summaryIcon = false) {
            const node = document.createElement('button');
            node.type = 'button';
            node.className = 'saef-html__button lights-button' + (summaryIcon ? ' lights-button--summary' : '');
            node.dataset.key = key;
            node.dataset.observedState = state;
            node.dataset.state = failedKey === key ? 'error' : pending ? 'pending' : state;
            node.disabled = disabled;
            const accessibleLabel = label.replaceAll('\u00ad', '');
            node.title = accessibleLabel + ' · ' + description;
            node.setAttribute('aria-label', accessibleLabel + ' · ' + description);
            node.setAttribute('aria-busy', String(!!pending));
            const text = document.createElement('span');
            text.className = 'lights-label';
            text.textContent = label;
            node.append(text);
            node.addEventListener('click', () => requestOff(key));
            return node;
        }
        function render() {
            const focusedKey = root.contains(document.activeElement) ? document.activeElement.dataset.key : null;
            const elapsed = (performance.now() - receivedAt) / 1000;
            const disconnected = elapsed > 90;
            const entries = model.items.map(item => ({ ...item,
                // This view filter never changes the stored state or command catalogue.
                members: model.showUnavailable || item.operation === 'SUPPLY_OFF_V1' ? item.members : item.members.filter(m => m.available !== false)
            })).filter(item => item.members.length > 0).map(item => ({ item, state: describe(item, model.generatedAt + elapsed) }))
                .filter(({ item, state }) => item.canOff === true && state.on > 0);
            root.replaceChildren();
            const grid = document.createElement('div');
            grid.className = 'lights-grid';
            if (model.error || !entries.length) {
                const label = model.error ? 'Anzeige prüfen' : !model.items.length ? 'Keine Daten' : 'Kein Licht';
                grid.append(button(label, 'empty', 'empty', true, model.error || message || 'Keine erreichbare Leuchte als eingeschaltet gemeldet',
                    !model.error && model.items.length > 0));
            } else {
                const unavailable = !!pending || disconnected || !!model.error;
                grid.append(button(model.manualBatchLabel || 'alles aus', model.manualBatchLabel ? '!manual-off' : 'all', 'all', unavailable || model.canOffAll !== true,
                    message || model.manualBatchLabel || 'Alle konfigurierten Leuchten dieses Standorts ausschalten', true));
                for (const { item, state } of entries) {
                    grid.append(button(item.operation === 'SUPPLY_OFF_V1' ? item.label + '\nStrom AUS' : item.label, item.key, state.unknown > 0 ? 'unknown' : 'on', unavailable || !item.canOff,
                        failedKey === item.key ? message : pending ? 'Ausschaltauftrag läuft' : state.unknown > 0
                            ? item.operation === 'SUPPLY_OFF_V1' ? supplyDescription(item) : 'Letzter Zustand unklar. Ausschalten' : 'EIN. Ausschalten'));
                }
            }
            const result = document.createElement('span');
            result.className = 'lights-accessible-status';
            result.setAttribute('role', 'status');
            result.setAttribute('aria-live', 'polite');
            result.textContent = disconnected ? 'Verbindung nicht bestätigt. Letzter empfangener Stand.' : message;
            root.append(grid, result);
            if (focusedKey) {
                const target = [...root.querySelectorAll('button')].find(node => node.dataset.key === focusedKey && !node.disabled);
                if (target) target.focus();
                else { root.tabIndex = -1; root.focus(); }
            }
        }
        function receive(data) {
            if (!data || !data.model || data.model.instanceID !== model.instanceID || data.model.generatedAt < model.generatedAt) return;
            if (!['snapshot', 'receipt'].includes(data.kind)) return;
            model = data.model;
            receivedAt = performance.now();
            if (data.kind === 'receipt' && data.requestID === pending) {
                const progress = describeProgress(data.progress, model);
                if (data.result === 'queued') {
                    awaitReceipt(pendingKey);
                    message = [resultText.queued, progress].filter(Boolean).join(' · ');
                    render();
                    return;
                }
                clearTimeout(pendingTimer);
                pending = null;
                message = resultText[data.result] || 'Unbekannte Auftragsrückmeldung. Zustand prüfen.';
                const supplyRequest = model.items.some(item => item.operation === 'SUPPLY_OFF_V1'
                    && (pendingKey === 'all' || pendingKey === '!manual-off' || item.key === pendingKey));
                if (data.result === 'unconfirmed' && supplyRequest) {
                    message = 'AUS-Auftrag bearbeitet. Die Auftragsrückmeldung bestätigt noch nicht, dass die Lampen dunkel sind.';
                }
                message = [message, progress].filter(Boolean).join(' · ');
                failedKey = data.result === 'off_observed' ? null : pendingKey;
                pendingKey = null;
            }
            render();
        }
        const freshnessTimer = setInterval(render, 15000);
        render();
        return { receive, dispose() { clearInterval(freshnessTimer); clearTimeout(pendingTimer); } };
    }
    window.ActiveLightsView = { mount, describe, supplyDescription };
})();
