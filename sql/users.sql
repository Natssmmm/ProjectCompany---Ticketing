-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 12, 2026 at 08:38 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `voltes_v`
--

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(80) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` varchar(30) NOT NULL DEFAULT 'user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `full_name` varchar(120) DEFAULT NULL,
  `job_title` varchar(120) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `password_enc` text DEFAULT NULL,
  `password_changed_at` datetime DEFAULT NULL,
  `avatar_path` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password_hash`, `role`, `created_at`, `full_name`, `job_title`, `active`, `must_change_password`, `password_enc`, `password_changed_at`, `avatar_path`) VALUES
(2, 'Super_IT', 'superit@company.com', '$2y$12$ujfdznfpTAwkuSopIyQsKemE4VGmeeGrDmBeTe10qYPqrsiVHrvim', 'super_it', '2026-12-10 00:46:48', NULL, NULL, 1, 0, NULL, NULL, NULL),
(3, 'OJT_Ivy', 'ivytorres435@gmail.com', '$2y$12$25F/BxTiv8TVroh0FozlK.9Cz9s9g0gbBF169Ce27c14CaTgMCx4C', 'it_staff', '2026-12-10 01:07:09', 'Ivy Luz P. Torres', 'IT-Intern', 1, 0, 'El0M+LPYGukKmZN2r59427pSII/EbkM40Fr377G0CsUvla1bPuel', '2026-12-10 09:10:06', 'uploads/avatars/u3_34d8d52cefdf.jpg'),
(4, 'OJT_Nathaniel', 'Nathaniel052704@gmail.com', '$2y$12$Y9gU5h1zQk1xyq/gLVdrvOFZE2i62CxJUdN5CdnXtit/s1IJi1twu', 'it_staff', '2026-12-12 06:10:02', 'Nathaniel Aron S. Ababat', 'IT-Intern', 1, 0, 'K8/prSqJOnHA9kMx1MnQNd2OPPBS9wNHmzYj7CRtWFpIiMnzH1NttFjYO24=', '2026-12-12 14:15:49', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
