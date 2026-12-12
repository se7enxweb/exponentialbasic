CREATE TABLE eZBulkMail_Category (
  ID int NOT NULL DEFAULT 0,
  Name varchar(200) DEFAULT NULL,
  Description text DEFAULT NULL,
  IsPublic int NOT NULL DEFAULT 0,
  IsSingleCategory int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_Mail (
  ID int NOT NULL DEFAULT 0,
  UserID int DEFAULT 0,
  FromField varchar(100) DEFAULT NULL,
  FromName varchar(100) DEFAULT NULL,
  ReplyTo varchar(100) DEFAULT NULL,
  Subject varchar(255) DEFAULT NULL,
  BodyText text DEFAULT NULL,
  SentDate int DEFAULT 0,
  IsDraft int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_MailCategoryLink (
  MailID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  PRIMARY KEY (MailID,CategoryID)
);

CREATE TABLE eZBulkMail_MailTemplateLink (
  MailID int NOT NULL DEFAULT 0,
  TemplateID int NOT NULL DEFAULT 0,
  PRIMARY KEY (MailID)
);

CREATE TABLE eZBulkMail_SentLog (
  ID int NOT NULL DEFAULT 0,
  MailID int NOT NULL DEFAULT 0,
  Mail varchar(255) DEFAULT NULL,
  SentDate int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_SubscriptionAddress (
  ID int NOT NULL DEFAULT 0,
  Password varchar(50) NOT NULL DEFAULT '',
  EMail varchar(255) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_SubscriptionLink (
  CategoryID int NOT NULL DEFAULT 0,
  AddressID int NOT NULL DEFAULT 0,
  PRIMARY KEY (AddressID,CategoryID)
);

CREATE TABLE eZBulkMail_Template (
  ID int NOT NULL DEFAULT 0,
  Name varchar(200) DEFAULT NULL,
  Description text DEFAULT NULL,
  Header text DEFAULT NULL,
  Footer text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_GroupCategoryLink (
  CategoryID int NOT NULL DEFAULT 0,
  GroupID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CategoryID,GroupID)
);

CREATE TABLE eZBulkMail_Forgot (
  ID int NOT NULL DEFAULT 0,
  Mail varchar(255) NOT NULL DEFAULT '',
  Password varchar(50) NOT NULL DEFAULT '',
  Hash varchar(33) DEFAULT NULL,
  Time int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_CategoryDelay (
  ID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  AddressID int NOT NULL DEFAULT 0,
  Delay int DEFAULT 0,
  MailID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_Offset (
  ID int NOT NULL DEFAULT 0,
  Hour int DEFAULT NULL,
  Daily int DEFAULT NULL,
  Weekly int DEFAULT NULL,
  Monthly int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_SubscriptionCategorySettings (
  ID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  AddressID int NOT NULL DEFAULT 0,
  Delay int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_UserCategoryDelay (
  ID int NOT NULL DEFAULT 0,
  CategoryID int DEFAULT 0,
  UserID int DEFAULT 0,
  Delay int DEFAULT 0,
  MailID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBulkMail_UserCategoryLink (
  UserID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  PRIMARY KEY (UserID,CategoryID)
);

CREATE TABLE eZBulkMail_UserCategorySettings (
  ID int NOT NULL DEFAULT 0,
  CategoryID int DEFAULT 0,
  UserID int DEFAULT 0,
  Delay int DEFAULT 0,
  PRIMARY KEY (ID)
);