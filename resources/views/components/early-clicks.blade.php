{{--
    While the page is still loading, buttons are already on screen but Livewire,
    Alpine and the panel script have not started: a click on them would be lost,
    and a wire:submit form would go out as a plain browser submit. This holds the
    last such click or submit and replays it once the panel is ready, so
    confirmations (data-confirm) still open.
--}}
<script>
    (() => {
        const handler = /^(wire:click|x-on:click|@click)(?!\.outside)/;
        let pending = null;

        const heldElement = (event) => {
            if (event.type === 'submit') {
                const form = event.target;
                const handled = form instanceof HTMLFormElement
                    && (form.hasAttribute('data-confirm') || [...form.attributes].some((attribute) => attribute.name.startsWith('wire:submit')));

                return handled ? form : null;
            }

            const control = event.target instanceof Element
                ? event.target.closest('a, button, input, select, textarea, label, [role="button"], [data-confirm]')
                : null;

            if (control && (control.hasAttribute('data-confirm') || [...control.attributes].some((attribute) => handler.test(attribute.name)))) {
                return control;
            }

            return null;
        };

        const hold = (event) => {
            const element = heldElement(event);

            if (! element) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            pending = { element, submitter: event.submitter };
        };

        document.addEventListener('click', hold, true);
        document.addEventListener('submit', hold, true);

        document.addEventListener('livewire:initialized', () => {
            document.removeEventListener('click', hold, true);
            document.removeEventListener('submit', hold, true);

            if (! pending || ! pending.element.isConnected) {
                return;
            }

            const { element, submitter } = pending;

            pending = null;

            // Without the panel script nothing would ask first: drop the action instead.
            if (element.hasAttribute('data-confirm') && ! window.AdminPanel?.confirm) {
                return;
            }

            setTimeout(() => element instanceof HTMLFormElement
                ? element.requestSubmit(submitter && submitter.form === element ? submitter : undefined)
                : element.click());
        }, { once: true });
    })();
</script>
