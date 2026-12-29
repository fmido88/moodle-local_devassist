// Add, delete and restore capability rows without reloading the page.
(function() {
    var form = document.getElementById('devassist-caps-form');
    var template = document.getElementById('devassist-caprow');
    if (!form || !template) {
        return;
    }
    var list = form.querySelector('[data-region="rows"]');
    var data = form.querySelector('input[name="data"]');
    var undo = form.querySelector('[data-action="undo"]');
    var deleted = [];

    var add = function(row) {
        var node = template.content.firstElementChild.cloneNode(true);
        node.extra = row.extra || {};
        node.querySelectorAll('[data-field]').forEach(function(element) {
            var value = row[element.dataset.field];
            if (value !== undefined) {
                element.value = value;
            }
        });
        node.querySelectorAll('[data-risk]').forEach(function(element) {
            element.checked = (row.risks & element.dataset.risk) !== 0;
        });
        node.querySelectorAll('[data-archetype]').forEach(function(element) {
            element.value = (row.archetypes || {})[element.dataset.archetype] || 0;
        });
        list.appendChild(node);
        return node;
    };

    var read = function(node) {
        var row = {extra: node.extra, risks: 0, archetypes: {}};
        node.querySelectorAll('[data-field]').forEach(function(element) {
            row[element.dataset.field] = element.value;
        });
        node.querySelectorAll('[data-risk]').forEach(function(element) {
            if (element.checked) {
                row.risks |= element.dataset.risk;
            }
        });
        node.querySelectorAll('[data-archetype]').forEach(function(element) {
            row.archetypes[element.dataset.archetype] = Number(element.value);
        });
        return row;
    };

    JSON.parse(data.value || '[]').forEach(add);
    if (!list.children.length) {
        add({});
    }

    form.addEventListener('click', function(event) {
        var button = event.target.closest('[data-action]');
        if (!button) {
            return;
        }
        if (button.dataset.action === 'add') {
            add({}).querySelector('[data-field="name"]').focus();
        } else if (button.dataset.action === 'delete') {
            var node = button.closest('[data-region="capability"]');
            deleted.push({node: node, next: node.nextElementSibling});
            node.remove();
            undo.hidden = false;
        } else if (button.dataset.action === 'undo' && deleted.length) {
            var last = deleted.pop();
            list.insertBefore(last.node, last.next && last.next.parentNode === list ? last.next : null);
            undo.hidden = !deleted.length;
        }
    });

    form.addEventListener('submit', function() {
        data.value = JSON.stringify(Array.prototype.map.call(list.children, read));
    });
})();
