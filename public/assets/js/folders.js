(function () {
    'use strict';

    var explorer = document.getElementById('folder-explorer');
    if (!explorer) {
        return;
    }

    var createForm = document.getElementById('explorer-create');
    var newButton = document.getElementById('explorer-new-folder');
    var cancelButton = document.getElementById('explorer-create-cancel');
    if (newButton && createForm) {
        newButton.addEventListener('click', function () {
            createForm.hidden = false;
            var input = createForm.querySelector('input[name="name"]');
            if (input) {
                input.focus();
                input.select();
            }
        });
    }
    if (cancelButton && createForm) {
        cancelButton.addEventListener('click', function () {
            createForm.hidden = true;
        });
    }

    explorer.querySelectorAll('[data-tree-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            var node = button.closest('.explorer-tree-node');
            var children = node ? node.querySelector(':scope > .explorer-tree-children') : null;
            if (!children) {
                return;
            }
            var open = children.hasAttribute('hidden');
            if (open) {
                children.removeAttribute('hidden');
            } else {
                children.setAttribute('hidden', '');
            }
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            button.innerHTML = window.ArsipPintar && window.ArsipPintar.icon
                ? window.ArsipPintar.icon(open ? 'chevron-down' : 'chevron-right')
                : button.innerHTML;
        });
    });

    explorer.querySelectorAll('[data-explorer-item]').forEach(function (item) {
        item.addEventListener('click', function (event) {
            if (event.target.closest('a, button, summary, input, form, details')) {
                return;
            }
            explorer.querySelectorAll('[data-explorer-item].is-selected').forEach(function (row) {
                row.classList.remove('is-selected');
            });
            item.classList.add('is-selected');
        });
        item.addEventListener('dblclick', function (event) {
            if (event.target.closest('a, button, summary, input, form, details')) {
                return;
            }
            var href = item.getAttribute('data-href');
            if (href) {
                window.location.href = href;
            }
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.target && ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(event.target.tagName) !== -1) {
            return;
        }
        if (event.key === 'Backspace') {
            var up = explorer.getAttribute('data-up-url');
            if (up) {
                event.preventDefault();
                window.location.href = up;
            }
        }
        if (event.key === 'Enter') {
            var selected = explorer.querySelector('[data-explorer-item].is-selected');
            if (selected && selected.getAttribute('data-href')) {
                window.location.href = selected.getAttribute('data-href');
            }
        }
    });
})();
