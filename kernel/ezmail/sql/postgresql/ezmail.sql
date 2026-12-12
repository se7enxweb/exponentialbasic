CREATE TABLE eZMail_Account (
  ID int NOT NULL DEFAULT 0,
  UserID int DEFAULT 0,
  Name varchar(200) DEFAULT NULL,
  LoginName varchar(100) DEFAULT NULL,
  Password varchar(50) DEFAULT NULL,
  Server varchar(150) DEFAULT NULL,
  ServerPort int DEFAULT 0,
  DeleteFromServer int DEFAULT 1,
  ServerType int DEFAULT NULL,
  IsActive int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZMail_FetchedMail (
  UserID int NOT NULL DEFAULT 0,
  MessageID varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY (UserID,MessageID)
);

CREATE TABLE eZMail_FilterRule (
  ID int NOT NULL DEFAULT 0,
  UserID int NOT NULL DEFAULT 0,
  FolderID int NOT NULL DEFAULT 0,
  HeaderType int DEFAULT 0,
  CheckType int DEFAULT 0,
  MatchValue varchar(200) DEFAULT NULL,
  IsActive int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZMail_Folder (
  ID int NOT NULL DEFAULT 0,
  UserID int DEFAULT 0,
  ParentID int DEFAULT 0,
  Name varchar(200) DEFAULT NULL,
  FolderType int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZMail_Mail (
  ID int NOT NULL DEFAULT 0,
  UserID int DEFAULT 0,
  ToField varchar(100) DEFAULT NULL,
  FromField varchar(100) DEFAULT NULL,
  FromName varchar(100) DEFAULT NULL,
  Cc varchar(255) DEFAULT NULL,
  Bcc varchar(255) DEFAULT NULL,
  MessageID varchar(200) DEFAULT NULL,
  Reference varchar(100) DEFAULT NULL,
  ReplyTo varchar(100) DEFAULT NULL,
  Subject varchar(255) DEFAULT NULL,
  BodyText text DEFAULT NULL,
  Status int NOT NULL DEFAULT 0,
  Size int DEFAULT 0,
  UDate int DEFAULT 0,
  PRIMARY KEY (ID) 
);

CREATE TABLE eZMail_MailAttachmentLink (
  MailID int NOT NULL DEFAULT 0,
  FileID int NOT NULL DEFAULT 0,
  PRIMARY KEY (MailID,FileID)
);

CREATE TABLE eZMail_MailContactLink (
  ID int NOT NULL DEFAULT 0,
  MailID int NOT NULL DEFAULT 0,
  PersonID int DEFAULT NULL,
  CompanyID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZMail_MailFolderLink (
  MailID int NOT NULL DEFAULT 0,
  FolderID int NOT NULL DEFAULT 0,
  PRIMARY KEY (MailID,FolderID)
);

CREATE TABLE eZMail_MailImageLink (
  MailID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  PRIMARY KEY (MailID,ImageID)
);

