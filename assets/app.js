/* 本地网站中台 - 页面交互 */
(function () {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

    const siteModal = $('#siteModal');
    const categoryModal = $('#categoryModal');
    const siteForm = $('#siteForm');
    const categoryForm = $('#categoryForm');
    const localFields = $('#localFields');
    const fKind = $('#fKind');
    const fAutoColor = $('#fAutoColor');
    const fColorRow = $('#fColorRow');
    const toastWrap = $('#toastWrap');

    // 当前标签页：所有操作后刷新都保留在同一个 tab
    const activeTab = $('#siteGrid').dataset.tab || 'local';
    function reloadUrl() {
        return window.location.pathname + '?tab=' + encodeURIComponent(activeTab);
    }
    function reloadPage(delay) {
        window.setTimeout(() => { window.location.href = reloadUrl(); }, delay);
    }

    function syncColorFields() {
        fColorRow.classList.toggle('off', fAutoColor.checked);
    }
    fAutoColor.addEventListener('change', syncColorFields);

    function toast(message, isError) {
        const node = document.createElement('div');
        node.className = 'toast' + (isError ? ' error' : '');
        node.textContent = message;
        toastWrap.appendChild(node);
        window.setTimeout(() => node.remove(), 3200);
    }

    async function api(action, payload) {
        const response = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ action: action }, payload || {})),
        });
        const result = await response.json();
        if (!result.ok) {
            throw new Error(result.error || '操作失败');
        }
        return result.data;
    }

    function openModal(modal) {
        modal.hidden = false;
        const first = modal.querySelector('input:not([type="hidden"]), select');
        if (first) { window.setTimeout(() => first.focus(), 40); }
    }

    function closeModal(modal) {
        modal.hidden = true;
    }

    $$('[data-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(button.closest('.modal')));
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeModal(siteModal);
            closeModal(categoryModal);
        }
    });

    /* ---------- 主题 ---------- */
    const themeToggle = $('#themeToggle');
    const themeIcon = $('#themeIcon');
    function syncThemeIcon() {
        themeIcon.setAttribute('href', document.documentElement.getAttribute('data-theme') === 'dark' ? '#i-sun' : '#i-moon');
    }
    syncThemeIcon();
    themeToggle.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('site-hub-theme', next); } catch (err) { /* 忽略隐私模式 */ }
        syncThemeIcon();
    });

    /* ---------- 网站表单 ---------- */
    function syncKindFields() {
        const isLocal = fKind.value === 'local';
        const isApp = fKind.value === 'app';
        localFields.classList.toggle('off', !isLocal);
        $('#fUrlField').classList.toggle('off', isApp);
        $('#fExeField').classList.toggle('off', !isApp);
        $('#fUrl').required = !isApp;
        $('#fExePath').required = isApp;
        $('#fHost').required = isLocal;
        $('#fPort').required = isLocal;
    }
    fKind.addEventListener('change', syncKindFields);

    $('#openSiteModal').addEventListener('click', () => {
        siteForm.reset();
        $('#siteId').value = '';
        $('#siteModalTitle').textContent = '新增网站';
        $('#siteSubmit').textContent = '保存网站';
        if (!$('#fCategory').value) {
            const firstOption = $('#fCategory option');
            if (firstOption) { firstOption.selected = true; }
        }
        syncKindFields();
        fAutoColor.checked = true;
        syncColorFields();
        openModal(siteModal);
    });

    function fillSiteForm(card) {
        let data;
        try {
            data = JSON.parse(card.dataset.site);
        } catch (err) {
            toast('读取卡片资料失败', true);
            return;
        }

        $('#siteId').value = data.id;
        $('#fName').value = data.name;
        $('#fUrl').value = data.kind === 'app' ? '' : data.url;
        const prefix = 'sitehub://open?path=';
        $('#fExePath').value = data.url.startsWith(prefix)
            ? decodeURIComponent(data.url.slice(prefix.length))
            : '';
        $('#fCategory').value = data.categoryId;
        $('#fKind').value = data.kind;
        $('#fHost').value = data.host || '';
        $('#fPort').value = data.port || '';
        $('#fCwd').value = data.cwd || '';
        $('#fCommand').value = data.command || '';
        $('#fNote').value = data.note || '';
        fAutoColor.checked = !data.color;
        $('#fColor').value = data.color || '#1abc9c';
        $('#siteModalTitle').textContent = '编辑网站 · ' + data.name;
        $('#siteSubmit').textContent = '保存修改';
        syncKindFields();
        syncColorFields();
        openModal(siteModal);
    }

    siteForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = $('#siteSubmit');
        button.disabled = true;
        const payload = Object.fromEntries(new FormData(siteForm).entries());
        if (fAutoColor.checked) { payload.color = ''; }
        try {
            const isEdit = !!payload.id;
            await api(isEdit ? 'update_site' : 'add_site', payload);
            closeModal(siteModal);
            toast(isEdit ? '已保存修改' : '网站已添加');
            reloadPage(350);
        } catch (error) {
            toast(error.message, true);
            button.disabled = false;
        }
    });

    /* ---------- 卡片操作 ---------- */
    $('#siteGrid').addEventListener('click', async (event) => {
        const button = event.target.closest('[data-act]');
        if (!button) { return; }
        const card = button.closest('.site-card');
        const action = button.dataset.act;

        if (action === 'edit') {
            fillSiteForm(card);
            return;
        }

        if (action === 'move') {
            button.disabled = true;
            try {
                await api('move_site', { id: card.dataset.id, direction: button.dataset.direction });
                reloadPage(120);
            } catch (error) {
                toast(error.message, true);
                button.disabled = false;
            }
            return;
        }

        if (action === 'delete') {
            const name = $('.site-name', card).textContent.trim();
            if (!window.confirm('确定删除「' + name + '」这张卡片吗？')) { return; }
            try {
                await api('delete_site', { id: card.dataset.id });
                toast('已删除「' + name + '」');
                reloadPage(350);
            } catch (error) {
                toast(error.message, true);
            }
            return;
        }

        if (action === 'check') {
            let data;
            try {
                data = JSON.parse(card.dataset.site);
            } catch (err) {
                toast('读取站点资料失败', true);
                return;
            }
            button.disabled = true;
            try {
                const result = await api('check_port', { host: data.host, port: data.port });
                const dot = $('.status-dot', card);
                const label = $('.status-text', card);
                dot.classList.toggle('up', result.running);
                dot.classList.toggle('down', !result.running);
                label.textContent = result.running ? '运行中' : '未启动';
                toast(result.running ? '端口可连接，站点运行中' : '端口不可连接，站点未启动', !result.running);
            } catch (error) {
                toast(error.message, true);
            } finally {
                button.disabled = false;
            }
        }
    });

    /* ---------- 分类 ---------- */
    $('#openCategoryModal').addEventListener('click', () => {
        categoryForm.reset();
        $('#cColor').value = '#1abc9c';
        openModal(categoryModal);
    });

    $$('.swatch[data-color]').forEach((swatch) => {
        swatch.addEventListener('click', () => { $('#cColor').value = swatch.dataset.color; });
    });
    $$('.swatch[data-swatch-color]').forEach((swatch) => {
        swatch.addEventListener('click', () => {
            $('#fColor').value = swatch.dataset.swatchColor;
            fAutoColor.checked = false;
            syncColorFields();
        });
    });

    categoryForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const payload = Object.fromEntries(new FormData(categoryForm).entries());
        try {
            await api('add_category', payload);
            closeModal(categoryModal);
            toast('分类已创建');
            reloadPage(350);
        } catch (error) {
            toast(error.message, true);
        }
    });

    try {
        if (sessionStorage.getItem('site-hub-open-categories') === '1') {
            sessionStorage.removeItem('site-hub-open-categories');
            openModal(categoryModal);
        }
    } catch (err) { /* 忽略 */ }

    categoryModal.addEventListener('click', async (event) => {
        const moveButton = event.target.closest('[data-move-cat]');
        if (moveButton) {
            try {
                await api('move_category', { id: moveButton.dataset.moveCat, direction: moveButton.dataset.direction });
                try { sessionStorage.setItem('site-hub-open-categories', '1'); } catch (err) { /* 忽略 */ }
                window.location.href = reloadUrl();
            } catch (error) {
                toast(error.message, true);
            }
            return;
        }

        const button = event.target.closest('[data-del-cat]');
        if (!button) { return; }
        if (!window.confirm('确定删除这个分类吗？')) { return; }
        try {
            await api('delete_category', { id: button.dataset.delCat });
            toast('分类已删除');
            reloadPage(350);
        } catch (error) {
            toast(error.message, true);
        }
    });
})();
