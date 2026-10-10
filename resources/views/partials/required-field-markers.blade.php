<style data-required-field-standard>
    .required-field-marker {
        color: var(--bs-danger, #dc3545);
        font-weight: 700;
        margin-left: .2rem;
    }
</style>
<script data-required-field-standard>
    document.addEventListener('DOMContentLoaded', function () {
        function findFieldLabel(control) {
            if (control.id) {
                const explicitLabel = document.querySelector(`label[for="${CSS.escape(control.id)}"]`);
                if (explicitLabel) {
                    return explicitLabel;
                }
            }

            const wrappingLabel = control.closest('label');
            if (wrappingLabel) {
                return wrappingLabel;
            }

            const fieldContainer = control.closest('.form-check, .form-floating, .mb-2, .mb-3, .mb-4, [class*="col-"]');
            return fieldContainer?.querySelector('label') ?? null;
        }

        function syncRequiredMarker(control) {
            if (! control.matches('input, select, textarea')) {
                return;
            }

            const label = findFieldLabel(control);
            if (! label) {
                return;
            }

            const existingMarker = label.querySelector(':scope > .required-field-marker');
            if (control.required && ! existingMarker) {
                const marker = document.createElement('span');
                marker.className = 'required-field-marker';
                marker.setAttribute('aria-hidden', 'true');
                marker.textContent = '*';
                label.appendChild(marker);
            } else if (! control.required && existingMarker) {
                existingMarker.remove();
            }
        }

        function syncAllRequiredMarkers(root = document) {
            if (root.matches?.('input, select, textarea')) {
                syncRequiredMarker(root);
            }

            root.querySelectorAll?.('input, select, textarea').forEach(syncRequiredMarker);
        }

        syncAllRequiredMarkers();

        const observer = new MutationObserver(function (mutations) {
            for (const mutation of mutations) {
                if (mutation.type === 'attributes') {
                    syncRequiredMarker(mutation.target);
                    continue;
                }

                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType === Node.ELEMENT_NODE) {
                        syncAllRequiredMarkers(node);
                    }
                });
            }
        });

        observer.observe(document.body, {
            attributes: true,
            attributeFilter: ['required'],
            childList: true,
            subtree: true,
        });
    });
</script>
