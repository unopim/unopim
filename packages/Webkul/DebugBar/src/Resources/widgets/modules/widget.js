(function () {
    const csscls = PhpDebugBar.utils.makecsscls('phpdebugbar-widgets-');

    function appendMeta(item, key, title, value) {
        const meta = document.createElement('span');
        meta.title = title;
        meta.classList.add(csscls(key));
        meta.textContent = value;
        item.append(meta);
    }

    /**
     * Widget for the displaying all modules
     *
     * Options:
     *  - data
     */
    class ModulesWidget extends PhpDebugBar.Widget {
        get className() {
            return csscls('modules');
        }

        render() {
            let labels;

            this.list = new PhpDebugBar.Widgets.ListWidget({ itemRenderer(li, module) {
                const name = document.createElement('strong');
                name.classList.add(csscls('name'));
                name.textContent = module.name;
                li.append(name);

                for (const key of ['queries', 'views', 'models']) {
                    appendMeta(li, key, labels[key], module[key].length);
                }

                const table = document.createElement('table');
                table.classList.add(csscls('params'));
                const heading = document.createElement('th');
                heading.colSpan = 2;
                heading.textContent = labels.details;
                table.createTHead().insertRow().append(heading);
                const tbody = document.createElement('tbody');
                table.append(tbody);

                const addRow = (label, items, renderItem) => {
                    if (!items || !items.length) {
                        return;
                    }

                    const row = document.createElement('tr');
                    const nameTd = document.createElement('td');
                    nameTd.className = csscls('name');
                    nameTd.textContent = label;

                    const valueTd = document.createElement('td');
                    valueTd.className = csscls('value');

                    const list = new PhpDebugBar.Widgets.ListWidget({ itemRenderer: renderItem });
                    list.set('data', items);
                    valueTd.append(list.el);

                    row.append(nameTd, valueTd);
                    tbody.append(row);
                };

                addRow(labels.models, module.models, (item, model) => {
                    item.textContent = model;
                });

                addRow(labels.views, module.views, (item, view) => {
                    item.textContent = view;
                });

                addRow(labels.queries, module.queries, (item, query) => {
                    const sql = document.createElement('code');
                    sql.classList.add(csscls('sql'));
                    sql.innerHTML = PhpDebugBar.Widgets.highlight(query.sql, 'sql');
                    item.append(sql);

                    appendMeta(item, 'database', labels.connection, query.connection);
                    appendMeta(item, 'duration', labels.duration, query.duration_str);
                });

                table.hidden = true;
                li.append(table);
                li.style.cursor = 'pointer';
                li.addEventListener('click', (event) => {
                    if (window.getSelection().type === 'Range' || table.contains(event.target)) {
                        return;
                    }

                    table.hidden = !table.hidden;
                });
            } });

            this.el.append(this.list.el);

            this.bindAttr('data', function (data) {
                labels = data.labels;
                this.list.set('data', data.modules ?? []);
            });
        }
    }

    PhpDebugBar.Widgets.ModulesWidget = ModulesWidget;
})();
