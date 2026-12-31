document.addEventListener('submit', event => {
    const form = event.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});

document.addEventListener('change', event => {
    const inlineImageInput = event.target.closest('.inline-image-input');
    if (inlineImageInput) {
        const form = inlineImageInput.form;
        const body = form.querySelector('[name="body"]');
        const insertButton = form.querySelector('[data-insert-inline-images]');
        const status = form.querySelector('[data-inline-image-status]');
        const preview = form.querySelector('[data-inline-image-preview]');
        const files = Array.from(inlineImageInput.files || []);

        body.value = body.value.replace(/\[\[inline-image-\d+\]\]/g, '');
        preview.querySelectorAll('img').forEach(image => URL.revokeObjectURL(image.src));
        preview.replaceChildren();

        if (files.length > 5) {
            status.textContent = 'Choose no more than 5 images.';
            insertButton.disabled = true;
            return;
        }

        files.forEach((file, index) => {
            const item = document.createElement('figure');
            const image = document.createElement('img');
            const caption = document.createElement('figcaption');

            image.src = URL.createObjectURL(file);
            image.alt = file.name;
            caption.textContent = `Image ${index + 1}: ${file.name}`;
            item.append(image, caption);
            preview.append(item);
        });

        status.textContent = files.length
            ? 'The message will show each image where its placeholder is inserted.'
            : 'No inline images selected.';
        insertButton.disabled = files.length === 0;
        return;
    }

    const fileInput = event.target.closest('.file-input');
    if (fileInput) {
        const fileName = fileInput.form.querySelector('[data-file-name]');
        if (fileName) fileName.textContent = fileInput.files && fileInput.files.length
            ? fileInput.files[0].name
            : 'No file selected';
        return;
    }

    const picker = event.target.closest('.template-picker');
    if (!picker) return;

    const option = picker.selectedOptions[0];
    if (!option || !option.value) return;

    const form = picker.form;
    const subject = form.querySelector('[name="subject"]');
    const body = form.querySelector('[name="body"]');
    if (subject) subject.value = option.dataset.subject || '';
    if (body) body.value = option.dataset.body || '';
});

document.addEventListener('click', event => {
    const insertButton = event.target.closest('[data-insert-inline-images]');
    if (!insertButton) return;

    const form = insertButton.form;
    const imageInput = form.querySelector('.inline-image-input');
    const body = form.querySelector('[name="body"]');
    const files = Array.from(imageInput.files || []);
    if (!files.length || files.length > 5) return;

    const markers = files.map((file, index) => `[[inline-image-${index + 1}]]`).join('\n\n');
    const start = typeof body.selectionStart === 'number' ? body.selectionStart : body.value.length;
    const end = typeof body.selectionEnd === 'number' ? body.selectionEnd : body.value.length;
    body.setRangeText(markers, start, end, 'end');
    body.focus();
});

const configureScheduleInputs = () => {
    const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    const localNow = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16);

    document.querySelectorAll('[data-schedule-timezone]').forEach(timezoneInput => {
        const form = timezoneInput.form;
        const dateInput = form.querySelector('[data-schedule-datetime]');
        const timezoneLabel = form.querySelector('[data-schedule-timezone-label]');

        timezoneInput.value = timezone;
        if (dateInput) dateInput.min = localNow;
        if (timezoneLabel) timezoneLabel.textContent = `Time is shown in ${timezone}.`;
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', configureScheduleInputs, { once: true });
} else {
    configureScheduleInputs();
}
