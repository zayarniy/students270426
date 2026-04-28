-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Хост: 127.0.0.1
-- Время создания: Апр 28 2026 г., 13:50
-- Версия сервера: 10.4.32-MariaDB
-- Версия PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `students270426`
--

-- --------------------------------------------------------

--
-- Структура таблицы `audit_log`
--

CREATE TABLE `audit_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `action` varchar(50) NOT NULL COMMENT 'Действие (INSERT, UPDATE, DELETE)',
  `table_name` varchar(50) NOT NULL COMMENT 'Таблица',
  `record_id` int(10) UNSIGNED NOT NULL COMMENT 'ID записи',
  `old_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Старые данные' CHECK (json_valid(`old_data`)),
  `new_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Новые данные' CHECK (json_valid(`new_data`)),
  `user_ip` varchar(45) DEFAULT NULL COMMENT 'IP пользователя',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Лог изменений';

-- --------------------------------------------------------

--
-- Структура таблицы `calendar_events`
--

CREATE TABLE `calendar_events` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(255) NOT NULL DEFAULT 'Урок' COMMENT 'Название события',
  `description` text DEFAULT NULL COMMENT 'Описание события',
  `event_date` date NOT NULL COMMENT 'Дата события',
  `event_time` time DEFAULT NULL COMMENT 'Время события',
  `duration` int(10) UNSIGNED DEFAULT 60 COMMENT 'Продолжительность в минутах',
  `group_id` int(10) UNSIGNED NOT NULL COMMENT 'ID группы, для которой назначено событие',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Календарь событий для групп';

--
-- Дамп данных таблицы `calendar_events`
--

INSERT INTO `calendar_events` (`id`, `title`, `description`, `event_date`, `event_time`, `duration`, `group_id`, `created_at`, `updated_at`) VALUES
(1, 'Урок', '', '2026-04-29', '15:15:00', 60, 4, '2026-04-28 11:13:12', '2026-04-28 11:13:12');

-- --------------------------------------------------------

--
-- Структура таблицы `groups`
--

CREATE TABLE `groups` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL COMMENT 'Название группы',
  `description` text DEFAULT NULL COMMENT 'Описание группы',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Группы студентов';

--
-- Дамп данных таблицы `groups`
--

INSERT INTO `groups` (`id`, `name`, `description`, `created_at`, `updated_at`) VALUES
(1, 'Группа А', 'Утренняя группа', '2026-04-27 22:38:01', '2026-04-27 22:38:01'),
(2, 'Группа Б', 'Вечерняя группа', '2026-04-27 22:38:01', '2026-04-27 22:38:01'),
(4, 'Группа D', '', '2026-04-28 10:53:50', '2026-04-28 10:53:50');

-- --------------------------------------------------------

--
-- Структура таблицы `groups_history`
--

CREATE TABLE `groups_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `group_id` int(10) UNSIGNED NOT NULL,
  `action` enum('INSERT','UPDATE','DELETE') NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `changed_by` varchar(100) DEFAULT NULL,
  `changed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `groups_history`
--

INSERT INTO `groups_history` (`id`, `group_id`, `action`, `name`, `description`, `changed_by`, `changed_at`) VALUES
(1, 3, 'INSERT', 'Группа C', '', 'Admin', '2026-04-28 10:53:06'),
(2, 4, 'INSERT', 'Группа D', '', 'Admin', '2026-04-28 10:53:50');

-- --------------------------------------------------------

--
-- Структура таблицы `icons`
--

CREATE TABLE `icons` (
  `id` int(10) UNSIGNED NOT NULL,
  `code` varchar(50) NOT NULL COMMENT 'Уникальный код иконки',
  `unicode_char` varchar(10) NOT NULL COMMENT 'Unicode символ иконки',
  `name` varchar(100) NOT NULL COMMENT 'Название иконки',
  `description` text DEFAULT NULL COMMENT 'Описание значения иконки',
  `color` varchar(20) DEFAULT '#000000' COMMENT 'Цвет иконки',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Активна ли иконка',
  `sort_order` int(11) DEFAULT 0 COMMENT 'Порядок сортировки',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Доступные иконки для студентов';

--
-- Дамп данных таблицы `icons`
--

INSERT INTO `icons` (`id`, `code`, `unicode_char`, `name`, `description`, `color`, `is_active`, `sort_order`, `created_at`) VALUES
(1, 'excellent', '⭐', 'Отличник', 'Студент показывает выдающиеся результаты', '#FFD700', 1, 1, '2026-04-27 22:38:01'),
(2, 'good', '👍', 'Хорошо', 'Студент хорошо справляется', '#4CAF50', 1, 2, '2026-04-27 22:38:01'),
(3, 'warning', '⚠️', 'Требует внимания', 'Студенту нужна дополнительная помощь', '#FF9800', 1, 3, '2026-04-27 22:38:01'),
(4, 'homework', '📚', 'Долг по ДЗ', 'Есть невыполненные домашние задания', '#9C27B0', 1, 4, '2026-04-27 22:38:01'),
(5, 'absent', '❌', 'Пропуск', 'Был пропуск занятий', '#F44336', 1, 5, '2026-04-27 22:38:01'),
(6, 'late', '⏰', 'Опоздание', 'Часто опаздывает', '#FF5722', 1, 6, '2026-04-27 22:38:01'),
(7, 'active', '💪', 'Активный', 'Активно участвует в занятиях', '#2196F3', 1, 7, '2026-04-27 22:38:01'),
(8, 'creative', '🎨', 'Креативный', 'Творческий подход к задачам', '#E91E63', 1, 8, '2026-04-27 22:38:01');

-- --------------------------------------------------------

--
-- Структура таблицы `students`
--

CREATE TABLE `students` (
  `id` int(10) UNSIGNED NOT NULL,
  `last_name` varchar(100) NOT NULL COMMENT 'Фамилия',
  `first_name` varchar(100) NOT NULL COMMENT 'Имя',
  `patronymic` varchar(100) DEFAULT NULL COMMENT 'Отчество',
  `group_id` int(10) UNSIGNED NOT NULL COMMENT 'ID группы',
  `note` text DEFAULT NULL COMMENT 'Примечание',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Студенты';

--
-- Дамп данных таблицы `students`
--

INSERT INTO `students` (`id`, `last_name`, `first_name`, `patronymic`, `group_id`, `note`, `created_at`, `updated_at`) VALUES
(1, 'Иванов', 'Иван', 'Иванович', 1, 'Способный студент', '2026-04-27 22:38:01', '2026-04-27 22:38:01'),
(2, 'Zayarny', 'Андрей', 'sdsf', 2, '', '2026-04-28 10:45:34', '2026-04-28 10:45:55'),
(3, '234', '423', '234', 1, '', '2026-04-28 11:03:43', '2026-04-28 11:03:43'),
(4, '234', '234', '', 4, '', '2026-04-28 11:03:50', '2026-04-28 11:03:50');

-- --------------------------------------------------------

--
-- Структура таблицы `students_history`
--

CREATE TABLE `students_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL COMMENT 'ID студента',
  `action` enum('INSERT','UPDATE','DELETE') NOT NULL COMMENT 'Тип действия',
  `last_name` varchar(100) DEFAULT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `patronymic` varchar(100) DEFAULT NULL,
  `group_id` int(10) UNSIGNED DEFAULT NULL,
  `note` text DEFAULT NULL,
  `changed_by` varchar(100) DEFAULT NULL COMMENT 'Кто изменил',
  `changed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='История изменений студентов';

--
-- Дамп данных таблицы `students_history`
--

INSERT INTO `students_history` (`id`, `student_id`, `action`, `last_name`, `first_name`, `patronymic`, `group_id`, `note`, `changed_by`, `changed_at`) VALUES
(1, 2, 'INSERT', 'Zayarny', 'Андрей', 'sdsf', 1, '', 'Admin', '2026-04-28 10:45:34'),
(2, 2, 'UPDATE', 'Zayarny', 'Андрей', 'sdsf', 2, '', 'Admin', '2026-04-28 10:45:55'),
(3, 3, 'INSERT', '234', '423', '234', 1, '', 'Admin', '2026-04-28 11:03:43'),
(4, 4, 'INSERT', '234', '234', '', 4, '', 'Admin', '2026-04-28 11:03:50');

-- --------------------------------------------------------

--
-- Структура таблицы `student_icons_history`
--

CREATE TABLE `student_icons_history` (
  `id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL COMMENT 'ID студента',
  `icon_id` int(10) UNSIGNED NOT NULL COMMENT 'ID иконки',
  `event_id` int(10) UNSIGNED DEFAULT NULL COMMENT 'ID события (если иконка назначена за событие)',
  `assigned_by` varchar(100) DEFAULT NULL COMMENT 'Кто назначил',
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Дата назначения',
  `comment` text DEFAULT NULL COMMENT 'Комментарий к назначению'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='История назначенных иконок студентам';

--
-- Дамп данных таблицы `student_icons_history`
--

INSERT INTO `student_icons_history` (`id`, `student_id`, `icon_id`, `event_id`, `assigned_by`, `assigned_at`, `comment`) VALUES
(1, 3, 1, NULL, 'Admin', '2026-04-28 11:24:13', NULL),
(5, 4, 4, 1, 'Admin', '2026-04-28 11:40:05', NULL);

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `audit_log`
--
ALTER TABLE `audit_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_table_record` (`table_name`,`record_id`),
  ADD KEY `idx_audit_created` (`created_at`);

--
-- Индексы таблицы `calendar_events`
--
ALTER TABLE `calendar_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_event_date` (`event_date`),
  ADD KEY `idx_event_group` (`group_id`),
  ADD KEY `idx_event_datetime` (`event_date`,`event_time`);

--
-- Индексы таблицы `groups`
--
ALTER TABLE `groups`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_group_name` (`name`);

--
-- Индексы таблицы `groups_history`
--
ALTER TABLE `groups_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_groups_history_group` (`group_id`),
  ADD KEY `idx_groups_history_changed` (`changed_at`);

--
-- Индексы таблицы `icons`
--
ALTER TABLE `icons`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_icon_code` (`code`),
  ADD KEY `idx_icon_active` (`is_active`);

--
-- Индексы таблицы `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_student_group` (`group_id`),
  ADD KEY `idx_student_lastname` (`last_name`),
  ADD KEY `idx_student_firstname` (`first_name`);

--
-- Индексы таблицы `students_history`
--
ALTER TABLE `students_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_history_student` (`student_id`),
  ADD KEY `idx_history_changed` (`changed_at`);

--
-- Индексы таблицы `student_icons_history`
--
ALTER TABLE `student_icons_history`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_student_icon_event` (`student_id`,`icon_id`,`event_id`),
  ADD KEY `idx_history_student` (`student_id`),
  ADD KEY `idx_history_icon` (`icon_id`),
  ADD KEY `idx_history_event` (`event_id`),
  ADD KEY `idx_history_assigned` (`assigned_at`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `audit_log`
--
ALTER TABLE `audit_log`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `calendar_events`
--
ALTER TABLE `calendar_events`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT для таблицы `groups`
--
ALTER TABLE `groups`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT для таблицы `groups_history`
--
ALTER TABLE `groups_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT для таблицы `icons`
--
ALTER TABLE `icons`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT для таблицы `students`
--
ALTER TABLE `students`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT для таблицы `students_history`
--
ALTER TABLE `students_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT для таблицы `student_icons_history`
--
ALTER TABLE `student_icons_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `calendar_events`
--
ALTER TABLE `calendar_events`
  ADD CONSTRAINT `calendar_events_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ограничения внешнего ключа таблицы `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ограничения внешнего ключа таблицы `students_history`
--
ALTER TABLE `students_history`
  ADD CONSTRAINT `students_history_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `student_icons_history`
--
ALTER TABLE `student_icons_history`
  ADD CONSTRAINT `student_icons_history_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `student_icons_history_ibfk_2` FOREIGN KEY (`icon_id`) REFERENCES `icons` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `student_icons_history_ibfk_3` FOREIGN KEY (`event_id`) REFERENCES `calendar_events` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
