document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bulk-picker]').forEach(function (picker) {
        const search = picker.querySelector('[data-student-search]');
        const selectVisible = picker.querySelector('[data-select-visible]');
        const count = picker.querySelector('[data-selected-count]');
        const options = Array.from(picker.querySelectorAll('[data-student-option]'));

        function update() {
            const visible = options.filter((option) => !option.hidden);
            const selectedCount = options.filter((option) => option.querySelector('input[type="checkbox"]').checked).length;
            const visibleSelected = visible.filter((option) => option.querySelector('input[type="checkbox"]').checked).length;

            count.textContent = `${selectedCount} محدد`;
            selectVisible.checked = visible.length > 0 && visibleSelected === visible.length;
            selectVisible.indeterminate = visibleSelected > 0 && visibleSelected < visible.length;
            selectVisible.disabled = visible.length === 0;
        }

        if (search) {
            search.addEventListener('input', function () {
                const term = search.value.trim().toLocaleLowerCase();
                options.forEach(function (option) {
                    const haystack = ((option.dataset.search || '') + ' ' + option.textContent).toLocaleLowerCase();
                    option.hidden = !haystack.includes(term);
                });
                update();
            });
        }

        if (selectVisible) {
            selectVisible.addEventListener('change', function () {
                options.filter((option) => !option.hidden).forEach(function (option) {
                    option.querySelector('input[type="checkbox"]').checked = selectVisible.checked;
                });
                update();
            });
        }

        picker.addEventListener('change', function (event) {
            if (event.target.matches('.bulk-student-list input[type="checkbox"]')) update();
        });

        update();
    });
});
