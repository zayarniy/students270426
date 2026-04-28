-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Хост: 127.0.0.1
-- Время создания: Апр 28 2026 г., 18:34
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
(2, 'ОАИП', '', '2026-04-29', '16:00:00', 40, 56, '2026-04-28 15:21:14', '2026-04-28 15:21:14'),
(3, 'ОАИП', '', '2026-05-07', '09:40:00', 40, 55, '2026-04-28 16:13:15', '2026-04-28 16:13:15'),
(4, 'ОАИП', '', '2026-05-07', '10:35:00', 120, 56, '2026-04-28 16:15:10', '2026-04-28 16:15:50'),
(5, 'ИСРПО', '', '2026-05-07', '14:30:00', 120, 55, '2026-04-28 16:16:43', '2026-04-28 16:16:43'),
(6, 'ИСРПО', '', '2026-05-07', '00:55:00', 120, 56, '2026-04-28 16:17:49', '2026-04-28 16:17:49');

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
(55, 'ИС2.1', NULL, '2026-04-28 15:18:35', '2026-04-28 15:18:35'),
(56, 'ИС2.2', NULL, '2026-04-28 15:18:40', '2026-04-28 15:18:40');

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
(8, 'creative', '🎨', 'Креативный', 'Творческий подход к задачам', '#E91E63', 1, 8, '2026-04-27 22:38:01'),
(10, 'AI', '🤖', 'Искусственный интеллект', 'Использование искусственного интеллекта', '#000000', 1, 0, '2026-04-28 15:44:49'),
(11, '5', '5', '5', '', '#000000', 1, 0, '2026-04-28 15:45:09'),
(12, '4', '4', '4', '4', '#000000', 1, 0, '2026-04-28 15:45:15'),
(13, '3', '3', '3', '', '#000000', 1, 0, '2026-04-28 15:45:21'),
(14, '2', '2', '2', '', '#000000', 1, 0, '2026-04-28 15:45:30'),
(15, 'mouth', '😮', 'Болтал', '', '#000000', 1, 0, '2026-04-28 15:46:58'),
(16, 'bad', '🤬', 'Плохое поведение', '', '#000000', 1, 0, '2026-04-28 15:47:44'),
(17, 'silent', '😶', 'Молчаливый', '', '#000000', 1, 0, '2026-04-28 16:01:34'),
(18, 'sleep', '😴', 'Спал', '', '#000000', 1, 0, '2026-04-28 16:03:44');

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
(55, 'Алипкин', 'Василий', 'Васильевич', 55, '', '2026-04-28 15:18:35', '2026-04-28 15:18:35'),
(56, 'Бадер-Баер', 'Лев', 'Александрович', 55, '', '2026-04-28 15:18:36', '2026-04-28 15:18:36'),
(57, 'Большаков', 'Михаил', 'Сергеевич', 55, '', '2026-04-28 15:18:36', '2026-04-28 15:18:36'),
(58, 'Бородулина', 'Зоя', 'Алексеевна', 55, '', '2026-04-28 15:18:36', '2026-04-28 15:18:36'),
(59, 'Букреев', 'Александр', 'Антонович', 55, '', '2026-04-28 15:18:37', '2026-04-28 15:18:37'),
(60, 'Бутусов', 'Давид', 'Александрович', 55, '', '2026-04-28 15:18:37', '2026-04-28 15:18:37'),
(61, 'Василица', 'Александр', 'Александрович', 55, '', '2026-04-28 15:18:37', '2026-04-28 15:18:37'),
(62, 'Воробьев', 'Егор', 'Алексеевич', 55, '', '2026-04-28 15:18:37', '2026-04-28 15:18:37'),
(63, 'Еникеева', 'Алина', 'Рашидовна', 55, '', '2026-04-28 15:18:37', '2026-04-28 15:18:37'),
(64, 'Иманов', 'Гусейн', 'Рахибович', 55, '', '2026-04-28 15:18:38', '2026-04-28 15:18:38'),
(65, 'Кнышова', 'Ксения', '', 55, '', '2026-04-28 15:18:38', '2026-04-28 15:18:38'),
(66, 'Кулагин', 'Александр', 'Викторович', 55, '', '2026-04-28 15:18:38', '2026-04-28 15:18:38'),
(67, 'Курбаков', 'Иван', 'Александрович', 55, '', '2026-04-28 15:18:38', '2026-04-28 15:18:38'),
(68, 'Мурашова', 'Дарья', 'Сергеевна', 55, '', '2026-04-28 15:18:38', '2026-04-28 15:18:38'),
(69, 'Оганнисян', 'Левон', 'Арсенович', 55, '', '2026-04-28 15:18:38', '2026-04-28 15:18:38'),
(70, 'Очилова', 'Нозанин', 'Икромовна', 55, '', '2026-04-28 15:18:38', '2026-04-28 15:18:38'),
(71, 'Парфёнова', 'Арина', 'Дмитриевна', 55, '', '2026-04-28 15:18:39', '2026-04-28 15:18:39'),
(72, 'Плотникова', 'Мария', 'Антоновна', 55, '', '2026-04-28 15:18:39', '2026-04-28 15:18:39'),
(73, 'Пузаков', 'Артём', 'Алексеевич', 55, '', '2026-04-28 15:18:39', '2026-04-28 15:18:39'),
(74, 'Расулова', 'Хилола', 'Шакиржоновна', 55, '', '2026-04-28 15:18:39', '2026-04-28 15:18:39'),
(75, 'Ровенская', 'Алина', 'Евгеньевна', 55, '', '2026-04-28 15:18:39', '2026-04-28 15:18:39'),
(76, 'Трейберт', 'Всеволод', 'Игоревич', 55, '', '2026-04-28 15:18:39', '2026-04-28 15:18:39'),
(77, 'Тучаева', 'Петимат', 'Абубакаровна', 55, '', '2026-04-28 15:18:40', '2026-04-28 15:18:40'),
(78, 'Шемгохова', 'Рената', 'Эльдаровна', 55, '', '2026-04-28 15:18:40', '2026-04-28 15:18:40'),
(79, 'Юдина', 'Вероника', 'Вадимовна', 55, '', '2026-04-28 15:18:40', '2026-04-28 15:18:40'),
(80, 'Ануфриева', 'Аксинья', 'Руслановна', 56, '', '2026-04-28 15:18:40', '2026-04-28 15:18:40'),
(81, 'Бекетова', 'Ангелина', 'Денисовна', 56, '', '2026-04-28 15:18:40', '2026-04-28 15:18:40'),
(82, 'Брыкалов', 'Даниил', 'Андреевич', 56, '', '2026-04-28 15:18:41', '2026-04-28 15:18:41'),
(83, 'Воробьев', 'Арсений', 'Владимирович', 56, '', '2026-04-28 15:18:41', '2026-04-28 15:18:41'),
(84, 'Гооге', 'Евгений', 'Игоревич', 56, '', '2026-04-28 15:18:41', '2026-04-28 15:18:41'),
(85, 'Ерлыченкова', 'Валерия', 'Юрьевна', 56, '', '2026-04-28 15:18:41', '2026-04-28 15:18:41'),
(86, 'Замашкин', 'Даниил', 'Сергеевич', 56, '', '2026-04-28 15:18:41', '2026-04-28 15:18:41'),
(87, 'Ивашин', 'Олег', 'Сергеевич', 56, '', '2026-04-28 15:18:41', '2026-04-28 15:18:41'),
(88, 'Колобаев', 'Даниил', 'Артёмович', 56, '', '2026-04-28 15:18:42', '2026-04-28 15:18:42'),
(89, 'Копылов', 'Алексей', 'Романович', 56, '', '2026-04-28 15:18:42', '2026-04-28 15:18:42'),
(90, 'Кошель', 'Владислав', 'Витальевич', 56, '', '2026-04-28 15:18:42', '2026-04-28 15:18:42'),
(91, 'Лавров', 'Ярослав', 'Витальевич', 56, '', '2026-04-28 15:18:42', '2026-04-28 15:18:42'),
(92, 'Лебедева', 'София', 'Сергеевна', 56, '', '2026-04-28 15:18:42', '2026-04-28 15:18:42'),
(93, 'Малоголовкина', 'Софья', 'Александровна', 56, '', '2026-04-28 15:18:42', '2026-04-28 15:18:42'),
(94, 'Наржакупова', 'Сабина', 'Галымжановна', 56, '', '2026-04-28 15:18:42', '2026-04-28 15:18:42'),
(95, 'Неделько', 'Артемий', 'Эдуардович', 56, '', '2026-04-28 15:18:43', '2026-04-28 15:18:43'),
(96, 'Павлова', 'Вероника', 'Александровна', 56, '', '2026-04-28 15:18:43', '2026-04-28 15:18:43'),
(97, 'Папенкова', 'Ксения', 'Денисовна', 56, '', '2026-04-28 15:18:43', '2026-04-28 15:18:43'),
(98, 'Рузавина', 'Анна', 'Максимовна', 56, '', '2026-04-28 15:18:43', '2026-04-28 15:18:43'),
(99, 'Сайганова', 'Анна', 'Сергеевна', 56, '', '2026-04-28 15:18:44', '2026-04-28 15:18:44'),
(100, 'Свистунова', 'Анастасия', 'Дмитриевна', 56, '', '2026-04-28 15:18:44', '2026-04-28 15:18:44'),
(101, 'Тетрашвили', 'Елизавета', 'Алексеевна', 56, '', '2026-04-28 15:18:44', '2026-04-28 15:18:44'),
(102, 'Туринский', 'Руслан', 'Юсупович', 56, '', '2026-04-28 15:18:44', '2026-04-28 15:18:44'),
(103, 'Шепелева', 'Алиса', 'Дмитриевна', 56, '', '2026-04-28 15:18:44', '2026-04-28 15:18:44'),
(104, 'Юхименко', 'Павел', 'Сергеевич', 56, '', '2026-04-28 15:18:45', '2026-04-28 15:18:45');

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
(109, 55, 'INSERT', 'Алипкин', 'Василий', 'Васильевич', 55, '', 'Admin', '2026-04-28 15:18:36'),
(110, 56, 'INSERT', 'Бадер-Баер', 'Лев', 'Александрович', 55, '', 'Admin', '2026-04-28 15:18:36'),
(111, 57, 'INSERT', 'Большаков', 'Михаил', 'Сергеевич', 55, '', 'Admin', '2026-04-28 15:18:36'),
(112, 58, 'INSERT', 'Бородулина', 'Зоя', 'Алексеевна', 55, '', 'Admin', '2026-04-28 15:18:37'),
(113, 59, 'INSERT', 'Букреев', 'Александр', 'Антонович', 55, '', 'Admin', '2026-04-28 15:18:37'),
(114, 60, 'INSERT', 'Бутусов', 'Давид', 'Александрович', 55, '', 'Admin', '2026-04-28 15:18:37'),
(115, 61, 'INSERT', 'Василица', 'Александр', 'Александрович', 55, '', 'Admin', '2026-04-28 15:18:37'),
(116, 62, 'INSERT', 'Воробьев', 'Егор', 'Алексеевич', 55, '', 'Admin', '2026-04-28 15:18:37'),
(117, 63, 'INSERT', 'Еникеева', 'Алина', 'Рашидовна', 55, '', 'Admin', '2026-04-28 15:18:37'),
(118, 64, 'INSERT', 'Иманов', 'Гусейн', 'Рахибович', 55, '', 'Admin', '2026-04-28 15:18:38'),
(119, 65, 'INSERT', 'Кнышова', 'Ксения', '', 55, '', 'Admin', '2026-04-28 15:18:38'),
(120, 66, 'INSERT', 'Кулагин', 'Александр', 'Викторович', 55, '', 'Admin', '2026-04-28 15:18:38'),
(121, 67, 'INSERT', 'Курбаков', 'Иван', 'Александрович', 55, '', 'Admin', '2026-04-28 15:18:38'),
(122, 68, 'INSERT', 'Мурашова', 'Дарья', 'Сергеевна', 55, '', 'Admin', '2026-04-28 15:18:38'),
(123, 69, 'INSERT', 'Оганнисян', 'Левон', 'Арсенович', 55, '', 'Admin', '2026-04-28 15:18:38'),
(124, 70, 'INSERT', 'Очилова', 'Нозанин', 'Икромовна', 55, '', 'Admin', '2026-04-28 15:18:39'),
(125, 71, 'INSERT', 'Парфёнова', 'Арина', 'Дмитриевна', 55, '', 'Admin', '2026-04-28 15:18:39'),
(126, 72, 'INSERT', 'Плотникова', 'Мария', 'Антоновна', 55, '', 'Admin', '2026-04-28 15:18:39'),
(127, 73, 'INSERT', 'Пузаков', 'Артём', 'Алексеевич', 55, '', 'Admin', '2026-04-28 15:18:39'),
(128, 74, 'INSERT', 'Расулова', 'Хилола', 'Шакиржоновна', 55, '', 'Admin', '2026-04-28 15:18:39'),
(129, 75, 'INSERT', 'Ровенская', 'Алина', 'Евгеньевна', 55, '', 'Admin', '2026-04-28 15:18:39'),
(130, 76, 'INSERT', 'Трейберт', 'Всеволод', 'Игоревич', 55, '', 'Admin', '2026-04-28 15:18:40'),
(131, 77, 'INSERT', 'Тучаева', 'Петимат', 'Абубакаровна', 55, '', 'Admin', '2026-04-28 15:18:40'),
(132, 78, 'INSERT', 'Шемгохова', 'Рената', 'Эльдаровна', 55, '', 'Admin', '2026-04-28 15:18:40'),
(133, 79, 'INSERT', 'Юдина', 'Вероника', 'Вадимовна', 55, '', 'Admin', '2026-04-28 15:18:40'),
(134, 80, 'INSERT', 'Ануфриева', 'Аксинья', 'Руслановна', 56, '', 'Admin', '2026-04-28 15:18:40'),
(135, 81, 'INSERT', 'Бекетова', 'Ангелина', 'Денисовна', 56, '', 'Admin', '2026-04-28 15:18:41'),
(136, 82, 'INSERT', 'Брыкалов', 'Даниил', 'Андреевич', 56, '', 'Admin', '2026-04-28 15:18:41'),
(137, 83, 'INSERT', 'Воробьев', 'Арсений', 'Владимирович', 56, '', 'Admin', '2026-04-28 15:18:41'),
(138, 84, 'INSERT', 'Гооге', 'Евгений', 'Игоревич', 56, '', 'Admin', '2026-04-28 15:18:41'),
(139, 85, 'INSERT', 'Ерлыченкова', 'Валерия', 'Юрьевна', 56, '', 'Admin', '2026-04-28 15:18:41'),
(140, 86, 'INSERT', 'Замашкин', 'Даниил', 'Сергеевич', 56, '', 'Admin', '2026-04-28 15:18:41'),
(141, 87, 'INSERT', 'Ивашин', 'Олег', 'Сергеевич', 56, '', 'Admin', '2026-04-28 15:18:41'),
(142, 88, 'INSERT', 'Колобаев', 'Даниил', 'Артёмович', 56, '', 'Admin', '2026-04-28 15:18:42'),
(143, 89, 'INSERT', 'Копылов', 'Алексей', 'Романович', 56, '', 'Admin', '2026-04-28 15:18:42'),
(144, 90, 'INSERT', 'Кошель', 'Владислав', 'Витальевич', 56, '', 'Admin', '2026-04-28 15:18:42'),
(145, 91, 'INSERT', 'Лавров', 'Ярослав', 'Витальевич', 56, '', 'Admin', '2026-04-28 15:18:42'),
(146, 92, 'INSERT', 'Лебедева', 'София', 'Сергеевна', 56, '', 'Admin', '2026-04-28 15:18:42'),
(147, 93, 'INSERT', 'Малоголовкина', 'Софья', 'Александровна', 56, '', 'Admin', '2026-04-28 15:18:42'),
(148, 94, 'INSERT', 'Наржакупова', 'Сабина', 'Галымжановна', 56, '', 'Admin', '2026-04-28 15:18:42'),
(149, 95, 'INSERT', 'Неделько', 'Артемий', 'Эдуардович', 56, '', 'Admin', '2026-04-28 15:18:43'),
(150, 96, 'INSERT', 'Павлова', 'Вероника', 'Александровна', 56, '', 'Admin', '2026-04-28 15:18:43'),
(151, 97, 'INSERT', 'Папенкова', 'Ксения', 'Денисовна', 56, '', 'Admin', '2026-04-28 15:18:43'),
(152, 98, 'INSERT', 'Рузавина', 'Анна', 'Максимовна', 56, '', 'Admin', '2026-04-28 15:18:43'),
(153, 99, 'INSERT', 'Сайганова', 'Анна', 'Сергеевна', 56, '', 'Admin', '2026-04-28 15:18:44'),
(154, 100, 'INSERT', 'Свистунова', 'Анастасия', 'Дмитриевна', 56, '', 'Admin', '2026-04-28 15:18:44'),
(155, 101, 'INSERT', 'Тетрашвили', 'Елизавета', 'Алексеевна', 56, '', 'Admin', '2026-04-28 15:18:44'),
(156, 102, 'INSERT', 'Туринский', 'Руслан', 'Юсупович', 56, '', 'Admin', '2026-04-28 15:18:44'),
(157, 103, 'INSERT', 'Шепелева', 'Алиса', 'Дмитриевна', 56, '', 'Admin', '2026-04-28 15:18:44'),
(158, 104, 'INSERT', 'Юхименко', 'Павел', 'Сергеевич', 56, '', 'Admin', '2026-04-28 15:18:45');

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
(8, 67, 7, NULL, 'Admin', '2026-04-28 15:22:22', NULL),
(10, 96, 6, 2, 'Admin', '2026-04-28 15:30:26', NULL),
(12, 100, 2, NULL, 'Admin', '2026-04-28 15:37:53', NULL),
(18, 96, 7, NULL, 'Admin', '2026-04-28 16:07:22', NULL),
(19, 95, 2, NULL, 'Admin', '2026-04-28 16:07:31', NULL),
(20, 94, 7, NULL, 'Admin', '2026-04-28 16:07:35', NULL),
(21, 92, 7, NULL, 'Admin', '2026-04-28 16:07:41', NULL),
(22, 90, 7, NULL, 'Admin', '2026-04-28 16:07:48', NULL),
(23, 87, 1, NULL, 'Admin', '2026-04-28 16:07:54', NULL),
(24, 85, 7, NULL, 'Admin', '2026-04-28 16:08:01', NULL),
(26, 88, 7, NULL, 'Admin', '2026-04-28 16:08:48', NULL);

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
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT для таблицы `groups`
--
ALTER TABLE `groups`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=57;

--
-- AUTO_INCREMENT для таблицы `groups_history`
--
ALTER TABLE `groups_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT для таблицы `icons`
--
ALTER TABLE `icons`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT для таблицы `students`
--
ALTER TABLE `students`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=105;

--
-- AUTO_INCREMENT для таблицы `students_history`
--
ALTER TABLE `students_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=159;

--
-- AUTO_INCREMENT для таблицы `student_icons_history`
--
ALTER TABLE `student_icons_history`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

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
