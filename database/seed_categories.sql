-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: arkasloka_db
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,NULL,'Hasil Pertanian','hasil-pertanian','Beras, jagung, cabai, tomat, sayuran, dan hasil panen lainnya','active','2026-11-26 14:18:25'),(2,NULL,'Buah-buahan','buah-buahan','Buah segar hasil perkebunan dan pertanian','active','2026-11-26 14:18:25'),(3,NULL,'Bibit dan Benih','bibit-dan-benih','Bibit tanaman, benih, dan tanaman hias','active','2026-11-26 14:18:25'),(4,NULL,'Perikanan','perikanan','Ikan, udang, dan produk perikanan lainnya','active','2026-11-26 14:18:25'),(5,NULL,'Peternakan','peternakan','Ayam, telur, daging, dan produk peternakan lainnya','active','2026-11-26 14:18:25'),(6,NULL,'Kebutuhan Pertanian dan Budidaya','kebutuhan-pertanian-dan-budidaya','Pupuk, media tanam, pot, dan peralatan budidaya','active','2026-11-26 14:18:25');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-29 13:16:09
