(function () {
    'use strict';
    const dialog = document.getElementById('bulletin-compose-dialog');
    if (!dialog) return;
    const open = document.getElementById('bulletin-compose-open');
    const picker = document.getElementById('bulletin-files');
    const pick = document.getElementById('bulletin-file-pick');
    const clear = document.getElementById('bulletin-file-clear');
    const names = document.getElementById('bulletin-file-names');

    open.addEventListener('click', () => dialog.showModal());
    dialog.querySelector('[data-close-bulletin-compose]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => open.focus());
    pick.addEventListener('click', () => picker.click());
    clear.addEventListener('click', () => {
        picker.value = '';
        names.textContent = '';
        clear.hidden = true;
        pick.focus();
    });
    picker.addEventListener('change', () => {
        const files = Array.from(picker.files);
        if (files.length > 5 || files.reduce((total, file) => total + file.size, 0) > 10 * 1024 * 1024) {
            picker.value = '';
            names.textContent = '最多 5 个附件，合计不能超过 10 MB。';
            clear.hidden = true;
            return;
        }
        names.textContent = files.map(file => file.name).join('、');
        clear.hidden = !files.length;
    });
}());
