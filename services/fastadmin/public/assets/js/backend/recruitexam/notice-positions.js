(function () {
    'use strict';
    const list = document.querySelector('.notice-position-list');
    const add = document.getElementById('notice-add-position');
    if (!list || !add) return;

    const dialog = document.getElementById('position-subject-dialog');
    const subjectNames = document.getElementById('position-subject-names');
    let activeSubjects;

    if (dialog) {
        dialog.addEventListener('close', function () {
            if (activeSubjects && dialog.returnValue === 'apply') activeSubjects.value = subjectNames.value.trim();
            activeSubjects = null;
        });
    }

    function updateControls() {
        const rows = Array.from(list.children);
        add.disabled = rows.length >= 50;
        rows.forEach(function (row, index) {
            row.querySelector('input').setAttribute('aria-label', '岗位 ' + (index + 1) + ' 名称');
            const quota = row.querySelector('[name="position_limits[]"]');
            if (quota) quota.setAttribute('aria-label', '岗位 ' + (index + 1) + ' 招聘名额');
            row.querySelectorAll('[data-position-condition]').forEach(function (control) {
                control.name = 'position_requirements[' + index + '][' + control.dataset.positionCondition + ']';
            });
            const subjects = row.querySelector('[data-edit-subjects]');
            if (subjects) subjects.setAttribute('aria-label', '设置岗位 ' + (index + 1) + ' 考试科目');
            const remove = row.querySelector('[data-remove-position]');
            remove.disabled = rows.length === 1;
            remove.setAttribute('aria-label', '移除岗位 ' + (index + 1));
        });
    }

    add.addEventListener('click', function () {
        const row = list.firstElementChild.cloneNode(true);
        const input = row.querySelector('input');
        input.value = '';
        const quota = row.querySelector('[name="position_limits[]"]');
        if (quota) quota.value = '1';
        const subjects = row.querySelector('[name="position_subjects[]"]');
        if (subjects) subjects.value = '';
        row.querySelectorAll('[data-position-condition]').forEach(function (control) {
            control.value = '';
        });
        list.appendChild(row);
        updateControls();
        input.focus();
    });
    list.addEventListener('click', function (event) {
        const subjectButton = event.target.closest('[data-edit-subjects]');
        if (subjectButton && dialog) {
            activeSubjects = subjectButton.closest('.notice-position-row').querySelector('[name="position_subjects[]"]');
            subjectNames.value = activeSubjects.value;
            dialog.returnValue = '';
            dialog.showModal();
            subjectNames.focus();
            return;
        }
        const remove = event.target.closest('[data-remove-position]');
        if (!remove || list.children.length <= 1) return;
        const row = remove.closest('.notice-position-row');
        const next = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        updateControls();
        next.querySelector('input').focus();
    });
    updateControls();
}());
