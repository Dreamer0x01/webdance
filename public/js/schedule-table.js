/**
 * Таблица расписания доступных занятий.
 *
 * Данные приходят одним запросом, сортировку и постраничность делает DataTables
 * на клиенте: расписание студии невелико, серверная обработка тут избыточна.
 *
 * Каждая колонка сортируется по отдельному значению из ответа: дата по «Y-m-d»,
 * день недели по номеру, название по чистому тексту без ссылки.
 */
document.addEventListener('DOMContentLoaded', function () {
    var container = document.getElementById('schedule-table');

    if (!container)
    {
        return;
    }

    var modalElement = document.getElementById('lesson-info-modal');
    var modal = modalElement ? new bootstrap.Modal(modalElement) : null;

    var table = new DataTable('#schedule-table', {
        ajax: {
            url: container.dataset.url,
            dataSrc: 'data'
        },
        order: [[0, 'asc'], [2, 'asc']],
        pageLength: 10,
        lengthChange: false,
        columns: [
            {
                data: 'date_display',
                title: 'Дата',
                render: function (data, type, row) {
                    return type === 'sort' || type === 'type' ? row.date_sort : data;
                }
            },
            {
                data: 'weekday_display',
                title: 'День недели',
                render: function (data, type, row) {
                    return type === 'sort' || type === 'type' ? row.weekday_sort : data;
                }
            },
            {
                data: 'time_display',
                title: 'Время',
                render: function (data, type, row) {
                    return type === 'sort' || type === 'type' ? row.time_sort : data;
                }
            },
            {
                data: 'room',
                title: 'Зал',
                className: 'text-center'
            },
            {
                data: 'lesson_name',
                title: 'Занятие',
                render: function (data, type) {
                    // Для сортировки и поиска — чистое название, без разметки ссылки.
                    if (type !== 'display')
                    {
                        return data;
                    }

                    var link = document.createElement('a');
                    link.href = '#';
                    link.className = 'js-lesson-info';
                    link.textContent = data;

                    return link.outerHTML;
                }
            },
            {
                data: 'is_registered',
                title: 'Запись',
                className: 'text-end',
                render: function (data, type, row) {
                    if (type !== 'display')
                    {
                        return data ? 1 : 0;
                    }

                    var link = document.createElement('a');
                    link.href = row.url;

                    if (data)
                    {
                        link.className = 'btn btn-sm btn-outline-danger';
                        link.textContent = 'Выписаться';
                    }
                    else if (row.seats_left < 1)
                    {
                        link.className = 'btn btn-sm btn-outline-secondary disabled';
                        link.textContent = 'Мест нет';
                    }
                    else
                    {
                        link.className = 'btn btn-sm btn-primary';
                        link.textContent = 'Записаться';
                    }

                    return link.outerHTML;
                }
            }
        ],
        language: {
            emptyTable: 'Доступных занятий пока нет',
            zeroRecords: 'Ничего не найдено',
            info: 'Показано _START_–_END_ из _TOTAL_',
            infoEmpty: 'Записей нет',
            infoFiltered: '(отобрано из _MAX_)',
            search: 'Поиск:',
            loadingRecords: 'Загрузка…',
            processing: 'Обработка…',
            paginate: {
                first: 'Первая',
                last: 'Последняя',
                next: 'Следующая',
                previous: 'Предыдущая'
            }
        }
    });

    // Описание занятия показываем из данных строки: в разметку таблицы оно
    // не попадает, поэтому экранировать разметку не нужно — только текст.
    container.addEventListener('click', function (event) {
        var link = event.target.closest('.js-lesson-info');

        if (!link || !modal)
        {
            return;
        }

        event.preventDefault();

        var row = table.row(link.closest('tr')).data();

        modalElement.querySelector('.modal-title').textContent = row.lesson_name;
        modalElement.querySelector('.modal-body').textContent = row.lesson_description;

        modal.show();
    });
});
