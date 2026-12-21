(function ($) {
    'use strict';

    function materialRow(item) {
        item = item || {};
        var type = item.type || 'link';
        var $row = $(
            '<div class="materials-row border rounded-3 p-2 mb-2 bg-body-tertiary">' +
            '  <div class="row g-2 align-items-center">' +
            '    <div class="col-6 col-md-3">' +
            '      <select class="form-select form-select-sm mat-type" name="mat_type[]">' +
            '        <option value="link">Ссылка</option>' +
            '        <option value="text">Текст</option>' +
            '      </select>' +
            '    </div>' +
            '    <div class="col-6 col-md-4">' +
            '      <input class="form-control form-control-sm mat-title" type="text" name="mat_title[]" placeholder="Название (необязательно)">' +
            '    </div>' +
            '    <div class="col-10 col-md-4">' +
            '      <input class="form-control form-control-sm mat-link" type="url" name="mat_url[]" placeholder="https://…">' +
            '      <textarea class="form-control form-control-sm mat-text d-none" name="mat_text[]" rows="2" placeholder="Текст материала"></textarea>' +
            '    </div>' +
            '    <div class="col-2 col-md-1 text-end">' +
            '      <button type="button" class="btn btn-sm btn-outline-danger mat-remove" title="Удалить">&times;</button>' +
            '    </div>' +
            '  </div>' +
            '</div>'
        );
        $row.find('.mat-type').val(type);
        $row.find('.mat-title').val(item.title || '');
        if (type === 'text') {
            $row.find('.mat-link').addClass('d-none').val('');
            $row.find('.mat-text').removeClass('d-none').val(item.text || '');
        } else {
            $row.find('.mat-link').val(item.url || '');
        }
        return $row;
    }

    function formatPhone(raw) {
        var d = (raw || '').replace(/\D+/g, '');
        if (!d) {
            return '';
        }
        var s = '+' + d.charAt(0);
        if (d.length > 1) {
            s += ' (' + d.slice(1, 4);
            // пока код города не дописан, скобку всё равно закрываем:
            // иначе в поле висит «+7 (9» без пары
            if (d.length <= 4) {
                s += ')';
            }
        }
        if (d.length > 4) {
            s += ') ' + d.slice(4, 7);
        }
        if (d.length > 7) {
            s += '-' + d.slice(7, 9);
        }
        if (d.length > 9) {
            s += '-' + d.slice(9, 11);
        }
        return s;
    }

    function maskDigits(el, max) {
        var v = (el.value || '').replace(/\D+/g, '');
        if (max && v.length > max) {
            v = v.slice(0, max);
        }
        if (el.value !== v) {
            el.value = v;
        }
    }

    var EYE_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    var EYE_OFF_ICON = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>' +
        '<path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>' +
        '<path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>' +
        '<line x1="1" y1="1" x2="23" y2="23"/></svg>';

    function showToast(message, type) {
        type = type || 'success';
        var $wrap = $('#cms-toasts');
        if (!$wrap.length) {
            $wrap = $('<div id="cms-toasts" aria-live="polite"></div>').appendTo('body');
        }
        var $t = $('<div class="cms-toast alert alert-' + type + ' mb-0" role="alert">' + message + '</div>');
        $wrap.append($t);
        setTimeout(function () { $t.addClass('show'); }, 10);
        setTimeout(function () {
            $t.removeClass('show');
            setTimeout(function () { $t.remove(); }, 300);
        }, 4000);
    }

    /** Размер в байтах → «1,2 МБ» (для индикатора отправки). */
    function formatBytes(bytes) {
        if (bytes >= 1048576) {
            return (bytes / 1048576).toFixed(1).replace('.', ',') + ' МБ';
        }
        if (bytes >= 1024) {
            return Math.round(bytes / 1024) + ' КБ';
        }
        return bytes + ' Б';
    }

    /**
     * Проверяет размеры выбранных файлов до отправки: незачем грузить десятки
     * мегабайт, чтобы потом получить отказ сервера. Лимиты берём из data-*
     * формы, чтобы не дублировать серверные константы в JS.
     */
    function uploadSizeError(form) {
        var inputs = form.querySelectorAll('input[type="file"]');
        for (var i = 0; i < inputs.length; i++) {
            var input = inputs[i];
            var maxImage = parseInt(input.getAttribute('data-max-image') || '0', 10);
            var maxAudio = parseInt(input.getAttribute('data-max-audio') || '0', 10);
            var maxPdf = parseInt(input.getAttribute('data-max-pdf') || '0', 10);
            if (!maxImage && !maxAudio && !maxPdf) {
                continue;
            }
            var files = input.files || [];
            for (var j = 0; j < files.length; j++) {
                var file = files[j];
                var type = file.type || '';
                var isImage = type.indexOf('image/') === 0;
                var isPdf = type === 'application/pdf' || /\.pdf$/i.test(file.name || '');
                var max = isImage ? maxImage : (isPdf ? maxPdf : maxAudio);
                var label = isImage ? 'Изображение' : (isPdf ? 'PDF-файл' : 'Аудиозапись');
                if (max && file.size > max) {
                    return label + ' больше ' + formatBytes(max) +
                        '. Сократите запись или выберите файл поменьше';
                }
            }
        }
        return '';
    }

    /** Есть ли в форме выбранные файлы: прогресс отправки нужен только им. */
    function formHasFiles(form) {
        var inputs = form.querySelectorAll('input[type="file"]');
        for (var i = 0; i < inputs.length; i++) {
            if (inputs[i].files && inputs[i].files.length) {
                return true;
            }
        }
        return false;
    }

    $(function () {
        $(document).on('submit', 'form[method="post"][action]:not([data-no-ajax]):not([onsubmit])', function (e) {
            var form = this;
            var $form = $(form);
            var sizeError = uploadSizeError(form);
            if (sizeError) {
                e.preventDefault();
                showToast(sizeError, 'danger');
                return;
            }
            // кнопка может переопределять адрес через formaction (например, «Удалить»)
            var submitter = e.originalEvent && e.originalEvent.submitter;
            var action = (submitter && submitter.getAttribute('formaction')) || $form.attr('action');
            var $btn = $form.find('[type="submit"]');
            var wasDisabled = $btn.prop('disabled');
            var $progress = $form.find('[data-upload-progress]').first();
            // прогресс показываем только когда действительно едут файлы
            var showProgress = $progress.length > 0 && formHasFiles(form);
            e.preventDefault();
            if ($btn.length) {
                $btn.prop('disabled', true);
            }
            if (showProgress) {
                $progress.removeClass('d-none');
                $progress.find('[data-upload-percent]').text('0%');
                $progress.find('.progress-bar').css('width', '0%');
                $progress.find('[data-upload-label]').text('Отправка…');
            }
            $.ajax({
                url: action,
                method: 'POST',
                data: new FormData(this),
                processData: false,
                contentType: false,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                dataType: 'json',
                xhr: function () {
                    var xhr = new window.XMLHttpRequest();
                    if (!showProgress) {
                        return xhr;
                    }
                    // прогресс самой отправки: большая запись идёт десятки секунд,
                    // без него страница выглядит зависшей
                    xhr.upload.addEventListener('progress', function (ev) {
                        if (!ev.lengthComputable) {
                            return;
                        }
                        var pct = Math.round(ev.loaded / ev.total * 100);
                        $progress.find('[data-upload-percent]').text(pct + '%');
                        $progress.find('.progress-bar').css('width', pct + '%');
                        $progress.find('[data-upload-label]').text(pct >= 100
                            ? 'Обработка…'
                            : 'Отправка: ' + formatBytes(ev.loaded) + ' из ' + formatBytes(ev.total));
                    });
                    return xhr;
                }
            }).done(function (data) {
                if ($progress.length) {
                    $progress.addClass('d-none');
                }
                if (data && data.ok) {
                    if (data.navigate && data.redirect) {
                        window.location.href = data.redirect;
                        return;
                    }
                    // формы с data-ajax-navigate перезагружают страницу, чтобы
                    // показать новый файл/текст; но при ошибке валидации
                    // остаёмся на месте, чтобы не потерять введённое
                    var toast = data.toast && data.toast.message ? data.toast : null;
                    if ($form.is('[data-ajax-navigate]') && data.redirect
                            && !(toast && toast.type === 'danger')) {
                        window.location.href = data.redirect;
                        return;
                    }
                    if (toast) {
                        showToast(toast.message, toast.type || 'success');
                    } else {
                        showToast('Сохранено', 'success');
                    }
                } else if (data && data.error) {
                    showToast(data.error, 'danger');
                    if (data.reload) {
                        window.location.reload();
                        return;
                    }
                } else {
                    showToast('Что-то пошло не так', 'danger');
                }
                if ($btn.length) {
                    $btn.prop('disabled', wasDisabled);
                }
                var updateSel = $form.attr('data-ajax-update');
                if (updateSel && !(data.navigate && data.redirect)) {
                    $.get(window.location.href).done(function (html) {
                        var $parsed = $('<div>').append(html);
                        $(updateSel).each(function () {
                            var id = this.id;
                            if (!id) {
                                return;
                            }
                            var $fresh = $parsed.find('[id="' + id.replace(/"/g, '\\"') + '"]').first();
                            if ($fresh.length) {
                                $(this).replaceWith($fresh);
                            }
                        });
                    });
                }
            }).fail(function (jqXHR) {
                if ($progress.length) {
                    $progress.addClass('d-none');
                }
                if ($btn.length) {
                    $btn.prop('disabled', wasDisabled);
                }
                // 413 — сервер не принял файл целиком (лимит хостинга)
                if (jqXHR && jqXHR.status === 413) {
                    showToast('Файл слишком большой для сервера', 'danger');
                    return;
                }
                showToast('Ошибка сети. Попробуйте ещё раз.', 'danger');
            });
        });
    });

    $(function () {
        // Карточка «Явка» перерисовывается AJAX-обновлением (#attendance), поэтому
        // обработчик вешаем делегированно — иначе после сохранения формы он теряется.
        var updateReasonRequired = function ($form) {
            if (!$form || !$form.length) {
                return;
            }
            var $reason = $form.find('#attendance_reason');
            var v = $form.find('input[name="status"]:checked').val();
            $reason.prop('required', v === 'absent');
            $reason.attr('placeholder', v === 'absent' ? 'Обязательно укажите причину' : '');
        };
        $(document).on('change', '#attendance form input[name="status"]', function () {
            updateReasonRequired($(this).closest('form'));
        });
        $('#attendance form').each(function () {
            updateReasonRequired($(this));
        });

        $(document).on('input', '[data-bday-mask]', function () {
            maskDigits(this, parseInt($(this).attr('data-bday-mask'), 10) || 0);
        });

        $(document).on('change', 'input[name="birthday_no_year"]', function () {
            var $year = $('#' + this.id.replace(/_no_year$/, '_year'));
            if (!$year.length) {
                $year = $('[name="birthday_year"]').first();
            }
            $year.toggleClass('d-none', this.checked);
            if (this.checked) {
                $year.val('');
            }
        });

        var $helpNav = $('#help-nav');
        if ($helpNav.length) {
            var $helpSections = $('.help-section');
            var showHelpSection = function (name) {
                $helpSections.addClass('d-none');
                $('#help-' + name).removeClass('d-none');
                $helpNav.find('.active').removeClass('active').addClass('px-0').removeClass('px-1');
                var $link = $helpNav.find('[data-help="' + name + '"]');
                $link.addClass('active').addClass('px-1').removeClass('px-0');
            };
            $helpNav.on('click', 'a', function (e) {
                e.preventDefault();
                var name = $(this).data('help');
                showHelpSection(name);
                history.replaceState(null, '', '#help-' + name);
            });
            var initial = (location.hash || '').replace(/^#help-/, '');
            if (initial && $helpNav.find('[data-help="' + initial + '"]').length) {
                showHelpSection(initial);
            }

            var $helpVideoTabs = $('#helpVideoTabs');
            if ($helpVideoTabs.length && window.matchMedia
                && window.matchMedia('(max-width: 767.98px)').matches) {
                var verticalTab = $helpVideoTabs.find('[data-bs-target="#help-videos-vertical"]')[0];
                if (verticalTab && window.bootstrap && bootstrap.Tab) {
                    bootstrap.Tab.getOrCreateInstance(verticalTab).show();
                }
            }
        }

        $(document).on('click', '[data-bd-month]', function () {
            var n = $(this).data('bd-month');
            $('[data-bd-month]').removeClass('active');
            $(this).addClass('active');
            $('.bd-panel').addClass('d-none');
            $('.bd-panel[data-bd-panel="' + n + '"]').removeClass('d-none');
        });

        $('#contactFilter [data-cf]').on('click', function () {
            var term = $(this).data('cf');
            $('#contactFilter [data-cf]').removeClass('active');
            $(this).addClass('active');
            $('.cms-contact-row').each(function () {
                $(this).toggle(term === '' || $(this).data('term') === term);
            });
        });

        $('input[type="password"]').each(function () {
            var $input = $(this);
            if ($input.closest('.cms-pwd').length) {
                return;
            }
            $input.wrap('<div class="cms-pwd"></div>');
            $input.after('<button type="button" class="cms-pwd-btn" tabindex="-1" aria-label="Показать пароль">' + EYE_ICON + '</button>');
        });

        $(document).on('click', '.cms-pwd-btn', function () {
            var $wrap = $(this).closest('.cms-pwd');
            var $input = $wrap.find('input');
            var show = $input.attr('type') === 'password';
            $input.attr('type', show ? 'text' : 'password');
            $(this).attr('aria-label', show ? 'Скрыть пароль' : 'Показать пароль');
            $(this).html(show ? EYE_OFF_ICON : EYE_ICON);
            $input.trigger('focus');
        });

        var $materials = $('#materialsRows');
        if ($materials.length) {
            if (!$materials.children('.materials-row').length) {
                $materials.append(materialRow());
            }
            $materials.on('click', '.mat-remove', function () {
                var $rows = $materials.children('.materials-row');
                if ($rows.length > 1) {
                    $(this).closest('.materials-row').remove();
                } else {
                    $(this).closest('.materials-row').find('input, textarea').val('');
                }
            });
            $materials.on('change', '.mat-type', function () {
                var $row = $(this).closest('.materials-row');
                var isLink = $(this).val() === 'link';
                $row.find('.mat-link').toggleClass('d-none', !isLink);
                $row.find('.mat-text').toggleClass('d-none', isLink);
            });
            $('#matAdd').on('click', function () {
                $materials.append(materialRow());
            });
        }

        $('#geoGenerate').on('click', function () {
            var parts = [];
            ['region', 'district', 'locality', 'street'].forEach(function (id) {
                var v = $('#' + id).val().trim();
                if (v) {
                    parts.push(v);
                }
            });
            var house = $('#house').val().trim() + $('#house_letter').val().trim();
            if (house) {
                parts.push(house);
            }
            if (!parts.length) {
                return;
            }
            $('#geo_link').val('https://yandex.ru/maps/?text=' + encodeURIComponent(parts.join(', ')));
        });

        $('#photos').on('change', function () {
            var files = this.files;
            if (files && files.length > 10) {
                alert('Можно загрузить не более 10 фотографий за раз');
                this.value = '';
            }
        });

        var $userEdit = $('form[data-user-edit]');
        if ($userEdit.length) {
            var updateUserEditRequired = function () {
                var active = $userEdit.find('#is_active').is(':checked');
                $userEdit.find('#login').prop('required', active);
            };
            $userEdit.on('change', '#role', function () {
                var isGuest = $(this).val() === 'Гость';
                $userEdit.find('#is_active').prop('checked', !isGuest);
                updateUserEditRequired();
            });
            $userEdit.on('change', '#is_active', updateUserEditRequired);
            updateUserEditRequired();
        }

        $(document).on('input', '[data-phone-mask]', function (e) {
            var el = this;
            var ev = e.originalEvent || {};
            var deletion = typeof ev.inputType === 'string' && ev.inputType.indexOf('delete') !== -1;
            var digits = el.value.replace(/\D+/g, '');
            if (deletion) {
                digits = digits.slice(0, -1);
            }
            el.value = formatPhone(digits);
        });

        // Подсказки по похожести для полей «Статья» (справочник казны).
        var suggestTimers = {};
        $(document).on('input', 'input[data-article-suggest]', function () {
            var $input = $(this);
            var inputId = this.id;
            if (!inputId) {
                return;
            }
            var $box = $('.article-suggest[data-for="' + inputId + '"]');
            var url = $input.attr('data-suggest-url');
            if (!$box.length || !url) {
                return;
            }
            var kindSource = $input.attr('data-suggest-kind-source');
            var kind = (kindSource && $('#' + kindSource).length)
                ? $('#' + kindSource).val()
                : ($input.attr('data-article-suggest') || 'income');
            var q = this.value;

            clearTimeout(suggestTimers[inputId]);
            suggestTimers[inputId] = setTimeout(function () {
                if (q.trim().length < 2) {
                    $box.empty();
                    return;
                }
                $.getJSON(url, { kind: kind, q: q }).done(function (data) {
                    $box.empty();
                    if (!data || !data.items) {
                        return;
                    }
                    data.items.forEach(function (item) {
                        $('<button type="button" class="btn btn-sm btn-outline-secondary me-1 mb-1"></button>')
                            .text(item.name + ' · ' + item.score + '%')
                            .on('click', function () {
                                $input.val(item.name);
                                $box.empty();
                                $input.trigger('focus');
                            })
                            .appendTo($box);
                    });
                });
            }, 250);
        });

        // Просмотр фотографий места поверх страницы (затемнение + снимок по центру)
        function closeLightbox() {
            $('#cms-lightbox').removeClass('show');
            $('body').removeClass('cms-lightbox-open');
        }

        $(document).on('click', 'a[data-lightbox]', function (e) {
            e.preventDefault();
            var src = $(this).attr('data-lightbox') || $(this).attr('href');
            if (!src) {
                return;
            }
            var $box = $('#cms-lightbox');
            if (!$box.length) {
                $box = $('<div id="cms-lightbox" class="cms-lightbox" role="dialog" aria-modal="true" aria-label="Просмотр фотографии">' +
                    '<button type="button" class="cms-lightbox-close" aria-label="Закрыть">&times;</button>' +
                    '<img class="cms-lightbox-img" alt=""></div>').appendTo('body');
            }
            $box.find('img').attr('src', src).attr('alt', $(this).attr('title') || '');
            $box.addClass('show');
            $('body').addClass('cms-lightbox-open');
            $box.find('.cms-lightbox-close').trigger('focus');
        });

        $(document).on('click', '#cms-lightbox', function (e) {
            if (e.target === this || $(e.target).hasClass('cms-lightbox-close')) {
                closeLightbox();
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' || e.keyCode === 27) {
                closeLightbox();
            }
        });

        // Запись звука для конспекта встречи (MediaRecorder)
        var noteRec = null;
        var noteRecChunks = [];
        var noteRecTimer = null;
        var noteRecSeconds = 0;

        function noteRecStatus(text) {
            $('#noteRecStatus').text(text || '');
        }

        $(document).on('click', '#noteRecStart', function () {
            if (!navigator.mediaDevices || typeof window.MediaRecorder === 'undefined') {
                alert('Запись звука не поддерживается этим браузером. Прикрепите аудиофайл.');
                return;
            }
            navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                noteRecChunks = [];
                var mime = '';
                if (window.MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported('audio/webm;codecs=opus')) {
                    mime = 'audio/webm;codecs=opus';
                }
                // 32 кбит/с для речи: запись в ~4 раза меньше при том же
                // разборчивом звуке, поэтому и сохранение быстрее
                var recOpts = { audioBitsPerSecond: 32000 };
                if (mime) {
                    recOpts.mimeType = mime;
                }
                try {
                    noteRec = new MediaRecorder(stream, recOpts);
                } catch (err) {
                    noteRec = new MediaRecorder(stream);
                }
                noteRec.ondataavailable = function (e) {
                    if (e.data && e.data.size) {
                        noteRecChunks.push(e.data);
                    }
                };
                noteRec.onstop = function () {
                    stream.getTracks().forEach(function (t) { t.stop(); });
                    clearInterval(noteRecTimer);
                    var type = noteRec.mimeType || 'audio/webm';
                    var blob = new Blob(noteRecChunks, { type: type });
                    var ext = type.indexOf('ogg') >= 0 ? 'ogg' : 'webm';
                    try {
                        var dt = new DataTransfer();
                        dt.items.add(new File([blob], 'zapis-' + Date.now() + '.' + ext, { type: type }));
                        document.getElementById('note_audio').files = dt.files;
                        noteRecStatus('Запись готова: ' + Math.round(blob.size / 1024) + ' КБ');
                    } catch (err) {
                        noteRecStatus('Запись готова, но браузер не даёт прикрепить её к форме');
                    }
                    $('#noteRecStop').prop('disabled', true);
                    $('#noteRecStart').prop('disabled', false);
                };
                noteRec.start();
                noteRecSeconds = 0;
                $('#noteRecStart').prop('disabled', true);
                $('#noteRecStop').prop('disabled', false);
                noteRecStatus('Идёт запись… 0:00');
                noteRecTimer = setInterval(function () {
                    noteRecSeconds++;
                    var mm = Math.floor(noteRecSeconds / 60);
                    var ss = ('0' + (noteRecSeconds % 60)).slice(-2);
                    noteRecStatus('Идёт запись… ' + mm + ':' + ss);
                }, 1000);
            }).catch(function () {
                alert('Не удалось получить доступ к микрофону');
            });
        });

        $(document).on('click', '#noteRecStop', function () {
            clearInterval(noteRecTimer);
            if (noteRec && noteRec.state !== 'inactive') {
                noteRec.stop();
            }
        });

        // Универсальный редактор: панель форматирования + скрытое поле с HTML.
        // Работает для любой формы, где есть .cms-editor-area с data-editor-input.
        function syncEditor(editor) {
            if (!editor) {
                return;
            }
            var fieldId = editor.getAttribute('data-editor-input');
            var field = fieldId ? document.getElementById(fieldId) : null;
            if (field) {
                field.value = editor.innerHTML;
            }
        }

        /** Ближайший редактор для кнопки панели или поля. */
        function editorOf(el) {
            var wrap = el ? $(el).closest('.cms-editor')[0] : null;
            return wrap ? $(wrap).find('.cms-editor-area')[0] : null;
        }

        $(document).on('click', '[data-note-cmd]', function () {
            var cmd = $(this).attr('data-note-cmd');
            var arg = $(this).attr('data-note-arg') || null;
            var editor = editorOf(this);
            if (!editor) {
                return false;
            }
            editor.focus();
            if (cmd === 'link') {
                var url = window.prompt('Адрес ссылки', 'https://');
                if (!url) {
                    return false;
                }
                url = url.trim();
                if (!/^(https?:\/\/|mailto:)/i.test(url)) {
                    alert('Ссылка должна начинаться с http:// или https://');
                    return false;
                }
                document.execCommand('createLink', false, url);
            } else if (cmd === 'formatBlock') {
                // H3 и цитата работают как переключатели, как и списки:
                // повторное нажатие возвращает обычный абзац
                var want = String(arg).toLowerCase();
                var current = currentBlockTag(editor);
                var target = (current === want) ? 'p' : arg;
                document.execCommand('formatBlock', false, '<' + target + '>');
            } else {
                document.execCommand(cmd, false, null);
            }
            syncEditor(editor);
            return false;
        });

        // перед отправкой формы синхронизируем все редакторы внутри неё
        $(document).on('submit', 'form', function () {
            $(this).find('.cms-editor-area').each(function () {
                syncEditor(this);
            });
        });

        // --- Markdown в редакторе конспекта ---
        function mdEscape(text) {
            return String(text)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function mdInline(text) {
            var s = mdEscape(text);
            s = s.replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>');
            s = s.replace(/__([^_]+)__/g, '<b>$1</b>');
            s = s.replace(/~~([^~]+)~~/g, '<s>$1</s>');
            s = s.replace(/`([^`]+)`/g, '<code>$1</code>');
            s = s.replace(/\*([^*]+)\*/g, '<i>$1</i>');
            s = s.replace(/(^|[^_\w])_([^_]+)_/g, '$1<i>$2</i>');
            s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g, '<a href="$2">$1</a>');
            return s;
        }

        function mdToHtml(text) {
            var normalized = String(text).replace(/\r\n?/g, '\n').replace(/\n+$/, '');
            var lines = normalized.split('\n');
            // одна строка без блочных маркеров — вставляем как строчную разметку,
            // чтобы текст остался в текущем абзаце
            var hasBlock = lines.length > 1 || /^\s{0,3}(#{1,6}\s|>\s|[-*+]\s|\d+[.)]\s)/.test(normalized);
            if (!hasBlock) {
                return mdInline(normalized);
            }
            var out = [];
            var list = null;
            function closeList() {
                if (list) {
                    out.push('</' + list + '>');
                    list = null;
                }
            }
            lines.forEach(function (line) {
                var m;
                if (/^\s*$/.test(line)) {
                    closeList();
                    return;
                }
                if ((m = line.match(/^\s{0,3}(#{1,6})\s+(.*)$/))) {
                    closeList();
                    var lvl = m[1].length <= 3 ? 'h3' : 'h4';
                    out.push('<' + lvl + '>' + mdInline(m[2]) + '</' + lvl + '>');
                    return;
                }
                if ((m = line.match(/^\s{0,3}>\s?(.*)$/))) {
                    closeList();
                    out.push('<blockquote>' + mdInline(m[1]) + '</blockquote>');
                    return;
                }
                if ((m = line.match(/^\s{0,3}[-*+]\s+(.*)$/))) {
                    if (list !== 'ul') {
                        closeList();
                        out.push('<ul>');
                        list = 'ul';
                    }
                    out.push('<li>' + mdInline(m[1]) + '</li>');
                    return;
                }
                if ((m = line.match(/^\s{0,3}\d+[.)]\s+(.*)$/))) {
                    if (list !== 'ol') {
                        closeList();
                        out.push('<ol>');
                        list = 'ol';
                    }
                    out.push('<li>' + mdInline(m[1]) + '</li>');
                    return;
                }
                closeList();
                out.push('<p>' + mdInline(line) + '</p>');
            });
            closeList();
            return out.join('');
        }

        function looksLikeMarkdown(text) {
            return /(^|\n)\s{0,3}(#{1,6}\s|>\s|[-*+]\s|\d+[.)]\s)/.test(text)
                || /\*\*[^*\n]+\*\*|__[^_\n]+__|~~[^~\n]+~~|`[^`\n]+`|\[[^\]\n]+\]\(https?:\/\//.test(text)
                || /(^|[\s(])\*[^*\n]+\*($|[\s).,!?:;])/.test(text)
                || /(^|[\s(])_[^_\n]+_($|[\s).,!?:;])/.test(text);
        }

        /** Есть ли в HTML из буфера настоящее форматирование (а не просто обёртка). */
        function hasRealFormatting(html) {
            return /<(b|strong|i|em|u|s|strike|a|ul|ol|li|h[1-6]|blockquote|img|table)\b/i.test(html);
        }

        /** Узел текста под курсором, если курсор в редакторе. */
        function caretTextNode(editor) {
            var sel = window.getSelection();
            if (!editor || !sel || !sel.rangeCount) {
                return null;
            }
            var range = sel.getRangeAt(0);
            var node = range.startContainer;
            if (!editor.contains(node)) {
                return null;
            }
            return node.nodeType === 3 ? { node: node, offset: range.startOffset } : null;
        }

        /** Ближайший блочный элемент вокруг курсора (p, div, li, h3, blockquote…). */
        function currentBlockTag(editor) {
            var sel = window.getSelection();
            if (!editor || !sel || !sel.rangeCount) {
                return '';
            }
            var node = sel.getRangeAt(0).startContainer;
            if (!editor.contains(node)) {
                return '';
            }
            var el = node.nodeType === 3 ? node.parentNode : node;
            while (el && el !== editor && !/^(P|DIV|LI|H[1-6]|BLOCKQUOTE|PRE)$/.test(el.tagName)) {
                el = el.parentNode;
            }
            return (el && el !== editor) ? el.tagName.toLowerCase() : '';
        }

        /**
         * Сбрасывает «стиль ввода» Chrome после вставки: браузер оставляет
         * активным bold/italic, даже когда курсор уже вне <b>/<i>, и новый
         * текст печатается форматированным. Пустой selection не трогает текст.
         */
        function resetTypingStyle() {
            ['bold', 'italic', 'underline', 'strikeThrough'].forEach(function (cmd) {
                try {
                    if (document.queryCommandState(cmd)) {
                        document.execCommand(cmd, false, null);
                    }
                } catch (e) {
                    /* старые браузеры могут не поддерживать — не критично */
                }
            });
        }

        /**
         * Вставляет HTML в позицию курсора и ставит курсор ПОСЛЕ вставленного.
         * Через execCommand браузер оставлял курсор внутри <b>/<i>, и дальнейший
         * текст печатался тем же форматированием — поэтому вставляем вручную
         * через Range и явно переносим каретку за последний вставленный узел.
         */
        function insertHtmlAtCaret(editor, html) {
            var sel = window.getSelection();
            if (!editor || !sel || !sel.rangeCount) {
                return;
            }
            var range = sel.getRangeAt(0);
            if (!editor.contains(range.startContainer)) {
                return;
            }

            var temp = document.createElement('div');
            temp.innerHTML = html;
            var nodes = Array.prototype.slice.call(temp.childNodes);
            if (!nodes.length) {
                return;
            }
            var hasBlock = nodes.some(function (n) {
                return n.nodeType === 1 && /^(P|DIV|H[1-6]|UL|OL|LI|BLOCKQUOTE)$/.test(n.tagName);
            });

            var frag = document.createDocumentFragment();
            nodes.forEach(function (n) {
                frag.appendChild(n);
            });

            if (!hasBlock) {
                // строчная вставка — прямо в позицию курсора
                range.deleteContents();
                range.insertNode(frag);
                var caretInline = document.createRange();
                caretInline.setStartAfter(nodes[nodes.length - 1]);
                caretInline.collapse(true);
                sel.removeAllRanges();
                sel.addRange(caretInline);
                resetTypingStyle();
                return;
            }

            // блочная вставка — на уровне блоков, а не внутри абзаца
            var block = range.startContainer;
            block = block.nodeType === 3 ? block.parentNode : block;
            while (block && block !== editor && !/^(P|DIV|H[1-6]|UL|OL|LI|BLOCKQUOTE)$/.test(block.tagName)) {
                block = block.parentNode;
            }
            if (!block || block === editor) {
                block = null;
            }
            if (block && block.textContent.trim() === '') {
                block.parentNode.replaceChild(frag, block);
            } else if (block) {
                block.parentNode.insertBefore(frag, block.nextSibling);
            } else {
                editor.appendChild(frag);
            }

            // после блочной вставки продолжаем печатать с нового абзаца,
            // иначе курсор оказался бы внутри заголовка/цитаты
            var last = nodes[nodes.length - 1];
            var anchor = document.createElement('p');
            anchor.appendChild(document.createElement('br'));
            if (last.parentNode) {
                last.parentNode.insertBefore(anchor, last.nextSibling);
            }
            var caretBlock = document.createRange();
            caretBlock.setStart(anchor, 0);
            caretBlock.collapse(true);
            sel.removeAllRanges();
            sel.addRange(caretBlock);
            resetTypingStyle();
        }

        /** Блочные сокращения на пробел: «# », «> », «- », «1. ». */
        function applyBlockMarkdown(editor) {
            var sel = window.getSelection();
            if (!editor || !sel || !sel.rangeCount) {
                return false;
            }
            var range = sel.getRangeAt(0);
            var node = range.startContainer;
            if (!editor.contains(node)) {
                return false;
            }
            var block = node.nodeType === 3 ? node.parentNode : node;
            while (block && block !== editor && !/^(P|DIV|LI|H3|H4|BLOCKQUOTE)$/.test(block.tagName)) {
                block = block.parentNode;
            }
            if (!block || block === editor || block.childNodes.length !== 1) {
                return false;
            }
            var textNode = block.firstChild;
            if (!textNode || textNode.nodeType !== 3) {
                return false;
            }
            if (range.startContainer !== textNode || range.startOffset !== textNode.textContent.length) {
                return false;
            }
            var text = textNode.textContent;
            var cmd = null;
            var arg = null;
            if (/^#{1,6}\s$/.test(text)) {
                cmd = 'formatBlock';
                arg = 'h3';
            } else if (/^>\s$/.test(text)) {
                cmd = 'formatBlock';
                arg = 'blockquote';
            } else if (/^[-*+]\s$/.test(text)) {
                cmd = 'insertUnorderedList';
            } else if (/^\d+[.)]\s$/.test(text)) {
                cmd = 'insertOrderedList';
            }
            if (!cmd) {
                return false;
            }
            var r = document.createRange();
            r.setStart(textNode, 0);
            r.setEnd(textNode, textNode.textContent.length);
            sel.removeAllRanges();
            sel.addRange(r);
            document.execCommand('delete', false, null);
            if (cmd === 'formatBlock') {
                document.execCommand('formatBlock', false, '<' + arg + '>');
            } else {
                document.execCommand(cmd, false, null);
            }
            return true;
        }

        /** Строчные сокращения: **жирный**, *курсив*, ~~зачёркнутый~~, `код`, [текст](url). */
        function applyInlineMarkdown(editor, withSpace) {
            var caret = caretTextNode(editor);
            if (!caret) {
                return false;
            }
            var text = caret.node.textContent;
            var before = text.slice(0, caret.offset);
            var core = '(\\*\\*([^*\\n]+)\\*\\*|__([^_\\n]+)__|~~([^~\\n]+)~~|`([^`\\n]+)`|\\*([^*\\n]+)\\*|_([^_\\n]+)_|\\[([^\\]\\n]+)\\]\\((https?:\\/\\/[^)\\s]+)\\))';
            var re = new RegExp(core + (withSpace ? '[ \\u00A0]$' : '$'));
            var m = before.match(re);
            if (!m) {
                return false;
            }
            var html;
            if (m[2] !== undefined) {
                html = '<b>' + mdEscape(m[2]) + '</b>';
            } else if (m[3] !== undefined) {
                html = '<b>' + mdEscape(m[3]) + '</b>';
            } else if (m[4] !== undefined) {
                html = '<s>' + mdEscape(m[4]) + '</s>';
            } else if (m[5] !== undefined) {
                html = '<code>' + mdEscape(m[5]) + '</code>';
            } else if (m[6] !== undefined) {
                html = '<i>' + mdEscape(m[6]) + '</i>';
            } else if (m[7] !== undefined) {
                html = '<i>' + mdEscape(m[7]) + '</i>';
            } else {
                html = '<a href="' + mdEscape(m[9]) + '">' + mdEscape(m[8]) + '</a>';
            }
            var start = caret.offset - m[0].length;
            var range = document.createRange();
            range.setStart(caret.node, start);
            range.setEnd(caret.node, caret.offset);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
            insertHtmlAtCaret(editor, html + (withSpace ? ' ' : ''));
            return true;
        }

        $(document).on('input', '.cms-editor-area', function () {
            var editor = this;
            syncEditor(editor);
            var caret = caretTextNode(editor);
            if (!caret || caret.offset === 0) {
                return;
            }
            // Chrome хранит пробел в конце строки как неразрывный (&nbsp;)
            var last = caret.node.textContent.charAt(caret.offset - 1);
            if (last !== ' ' && last !== '\u00A0') {
                return;
            }
            if (applyBlockMarkdown(editor) || applyInlineMarkdown(editor, true)) {
                syncEditor(editor);
            }
        });

        // Enter в конце строки с Markdown: применяем форматирование до перевода строки
        $(document).on('keydown', '.cms-editor-area', function (e) {
            if (e.key !== 'Enter' || e.shiftKey || e.ctrlKey || e.metaKey) {
                return;
            }
            if (applyInlineMarkdown(this, false)) {
                syncEditor(this);
            }
        });

        // Вставка Markdown-текста: сразу превращаем в разметку
        $(document).on('paste', '.cms-editor-area', function (e) {
            var editor = this;
            var ev = e.originalEvent;
            if (!ev || !ev.clipboardData) {
                return;
            }
            var text = ev.clipboardData.getData('text/plain');
            if (!text || !looksLikeMarkdown(text)) {
                return;
            }
            // Браузер часто отдаёт text/html даже для простого текста —
            // тогда вставляем как текст и конвертируем Markdown сами
            var html = ev.clipboardData.getData('text/html');
            if (html && hasRealFormatting(html)) {
                return; // настоящее форматирование вставит браузер, сервер почистит
            }
            e.preventDefault();
            insertHtmlAtCaret(editor, mdToHtml(text));
            syncEditor(editor);
        });
    });

    // Карточка участника поверх страницы: фрагмент подгружается по клику на имя
    var userCardTrigger = null;

    function openUserCard(id, trigger) {
        var modalEl = document.getElementById('userCardModal');
        if (!modalEl || !id || !window.bootstrap) {
            return;
        }
        var body = modalEl.querySelector('[data-user-card-body]');
        var base = body ? body.getAttribute('data-url') : '';
        if (!body || !base) {
            return;
        }
        userCardTrigger = trigger || null;
        body.innerHTML = '<div class="text-center py-4 text-body-secondary">Загрузка…</div>';
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        fetch(base + '&id=' + encodeURIComponent(id), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.text();
            })
            .then(function (html) {
                body.innerHTML = html;
            })
            .catch(function () {
                body.innerHTML = '<div class="text-center text-body-secondary py-4">' +
                    'Не удалось загрузить карточку участника.</div>';
            });
    }

    $(document).on('click', '[data-user-card]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        openUserCard($(this).attr('data-user-card'), this);
    });

    // имя внутри кнопки-аккордеона: открываем по Enter/Space, не переключая карточку
    $(document).on('keydown', '[data-user-card]', function (e) {
        if (this.tagName === 'A') {
            return; // обычная ссылка: Enter обрабатывает браузер
        }
        if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
            e.preventDefault();
            e.stopPropagation();
            openUserCard($(this).attr('data-user-card'), this);
        }
    });

    $(document).on('hidden.bs.modal', '#userCardModal', function () {
        var trigger = userCardTrigger;
        userCardTrigger = null;
        if (trigger && document.body.contains(trigger)) {
            trigger.focus();
        }
    });

    // Отметка присутствия за другого участника (Старший/Помощник):
    // при выборе участника подставляем его текущий статус и причину.
    $(document).on('change', '#att_user', function () {
        var $form = $(this).closest('form');
        var $opt = $(this).find('option:selected');
        var status = $opt.attr('data-status') || 'present';
        var reason = $opt.attr('data-reason') || '';
        $form.find('input[name="status"]').prop('checked', false);
        $form.find('#attendance_reason').val(reason);
        $form.find('input[name="status"][value="' + status + '"]').prop('checked', true).trigger('change');
    });

    // Встреча: при изменении даты и времени подставляем текст служения
    // (до 12:00 — Литургия), пока пользователь не выбрал его вручную
    $(function () {
        var $date = $('#date');
        var $types = $('input[name="service_type"]');
        if (!$date.length || !$types.length) {
            return;
        }
        var manual = false;
        $types.on('change', function () {
            manual = true;
        });
        $date.on('change input', function () {
            if (manual) {
                return;
            }
            var value = String($date.val() || '');
            if (value.indexOf('T') < 0) {
                return;
            }
            var hour = parseInt(value.split('T')[1].slice(0, 2), 10);
            if (isNaN(hour)) {
                return;
            }
            $types.filter('[value="' + (hour < 12 ? 'liturgy' : 'vespers') + '"]').prop('checked', true);
        });
    });

    // Настройки → «Обслуживание»: время дня включается вместе с флажком дня недели
    $(document).on('change', '.auto-meetings-table input[type="checkbox"]', function () {
        $(this).closest('tr').find('.auto-meetings-time').prop('disabled', !this.checked);
    });

    // Встреча: при смене даты пересчитываем список родительских событий
    // (показываем только те, чей период содержит новую дату), без перезагрузки.
    $(function () {
        var $parent = $('#parent_id');
        var $date = $('#date');
        if (!$parent.length || !$date.length || typeof $parent.data('parents-url') === 'undefined') {
            return;
        }
        var url = $parent.data('parents-url');
        var meetingId = $parent.data('meeting-id') || 0;
        var seq = 0;
        var timer = null;

        function refreshParents() {
            var keep = $parent.val() || '';
            var currentSeq = ++seq;
            $.getJSON(url, {
                id: meetingId,
                date: $date.val() || '',
                date_end: $('#date_end').val() || '',
                keep: keep
            }).done(function (data) {
                if (currentSeq !== seq || !data || !data.ok) {
                    return;
                }
                $parent.empty();
                $parent.append($('<option>').val('').text('— нет, самостоятельное —'));
                var options = data.options || [];
                $.each(options, function (i, option) {
                    var $option = $('<option>').val(option.id).text(option.label);
                    if (String(option.id) === String(keep)) {
                        $option.prop('selected', true);
                    }
                    $parent.append($option);
                });
                // если подходит ровно один родитель и ничего не выбрано —
                // подставляем его; пользователь может вернуть «нет, самостоятельное»
                if ($parent.val() === '' && options.length === 1) {
                    $parent.val(String(options[0].id));
                }
            });
        }

        function scheduleRefresh() {
            clearTimeout(timer);
            timer = setTimeout(refreshParents, 250);
        }

        $date.on('change input', scheduleRefresh);
        $('#date_end').on('change input', scheduleRefresh);
    });

    // Главная: состояние блока календаря запоминаем между перезагрузками (мобильная вёрстка)
    $(function () {
        var KEY = 'cms_home_calendar_open';
        var $cal = $('#homeCalDays');
        var $toggle = $('.cms-cal-toggle');
        if (!$cal.length || !$toggle.length) {
            return;
        }
        function remember(open) {
            $toggle.attr('aria-expanded', open ? 'true' : 'false');
            try {
                localStorage.setItem(KEY, open ? '1' : '0');
            } catch (e) {}
        }
        var stored = null;
        try {
            stored = localStorage.getItem(KEY);
        } catch (e) {}
        if (stored === '1') {
            $cal.addClass('show');
            $toggle.attr('aria-expanded', 'true');
        }
        $cal.on('show.bs.collapse', function () { remember(true); })
            .on('shown.bs.collapse', function () { remember(true); })
            .on('hide.bs.collapse', function () { remember(false); })
            .on('hidden.bs.collapse', function () { remember(false); });
    });
})(jQuery);