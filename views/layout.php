<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($config['app']['title']) ?></title>
    <link rel="stylesheet" href="assets/app.css">
</head>
<body>

<header>
    <div>
        <strong id="appTitle"><?= e($config['app']['title']) ?></strong>
        <small id="appSubtitle"><?= e($config['app']['subtitle']) ?></small>
        <small id="testBadge"<?= empty($config['app']['test_mode']) ? ' hidden' : '' ?>>ТЕСТОВЫЙ РЕЖИМ · без подключения к АТС</small>
    </div>
    <button id="refresh">Обновить</button>
</header>

<main>

<nav aria-label="Разделы">
    <button data-tab="monitor" class="active">Конференции</button>
    <button data-tab="directory">База абонентов</button>
    <button data-tab="settings">Настройки</button>
</nav>

<div id="notice" role="status">Загрузка…</div>

<!-- ==================== Мониторинг ==================== -->
<section id="monitor" class="tab">
    <h1>Конференции</h1>
    <p class="hint">
        Длительность отсчитывается с первого обнаружения абонента приложением
        и обновляется только по успешным наблюдениям.
        Фактическое подключение могло произойти раньше.
    </p>
    <div id="rooms"></div>
</section>

<!-- ==================== База абонентов ==================== -->
<section id="directory" class="tab" hidden>
    <div class="heading">
        <h1>База абонентов</h1>
        <button id="add">Добавить абонента</button>
    </div>
    <input id="search" type="search" placeholder="Телефон, имя или ВКСП" aria-label="Поиск абонентов">
    <div class="card scroll">
        <table>
            <thead>
                <tr>
                    <th>Телефон</th>
                    <th>Имя</th>
                    <th>ВКСП</th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="directoryRows"></tbody>
        </table>
    </div>
</section>

<!-- ==================== Настройки ==================== -->
<section id="settings" class="tab" hidden>
    <h1>Настройки</h1>
    <div class="card">
        <form id="settingsForm">
            <label>Заголовок
                <input name="title" maxlength="150" required>
            </label>
            <label>Подзаголовок
                <input name="subtitle" maxlength="150">
            </label>
            <label class="checkbox-label">
                <input type="checkbox" name="test_mode">
                <span>Тестовый режим</span>
            </label>
            <p class="hint">
                Тестовые база абонентов, кеш и наблюдения хранятся отдельно
                в var/demo/. Рабочая база не изменяется.
            </p>
            <label>Обновление таблицы, секунд (3–3600)
                <input type="number" name="poll_seconds" min="3" max="3600" required>
            </label>
            <label>Кеш ответа АТС, секунд (0–300)
                <input type="number" name="cache_ttl" min="0" max="300" required>
            </label>
            <label>Тайм-аут подключения и входа, секунд (1–60)
                <input type="number" name="timeout" min="1" max="60" required>
            </label>
            <label>Тайм-аут cfnstat, секунд (1–120)
                <input type="number" name="command_timeout" min="1" max="120" required>
            </label>
            <button type="submit">Сохранить настройки</button>
        </form>
        <p class="hint">
            Сохранённые значения имеют приоритет над config.php.
            IP, порт, логин, пароль и приглашения Telnet меняются только в config.php.
            Здесь они не выдаются и не принимаются API.
        </p>
    </div>
</section>

<!-- ==================== Редактор абонента ==================== -->
<section id="editor" class="card" hidden aria-label="Редактирование абонента">
    <h2 id="editorTitle">Абонент</h2>
    <form id="subscriberForm">
        <input type="hidden" name="originalNumber">
        <label>Телефон
            <input name="number" maxlength="64" pattern="[0-9+*#]{1,64}" required>
        </label>
        <label>Имя
            <input name="name" maxlength="150">
        </label>
        <label>Код ВКСП
            <input name="vksp" maxlength="150">
        </label>
        <div class="actions">
            <button type="submit">Сохранить</button>
            <button type="button" id="cancel">Отмена</button>
        </div>
        <p id="editorError" role="alert"></p>
    </form>
</section>

<footer>
    Опрос выполняется при открытой странице.
    Закрытие всех страниц прерывает наблюдение.
    Выход и повторное подключение между опросами могут остаться незамеченными.
</footer>

</main>

<script src="assets/app.js" defer></script>
</body>
</html>