Create TABLE eZFileManager_File (
  ID int NOT NULL DEFAULT 0,
  Name char(200) DEFAULT NULL,
  Description char(200) DEFAULT NULL,
  FileName char(200) DEFAULT NULL,
  OriginalFileName char(200) DEFAULT NULL,
  ReadPermission int DEFAULT 1,
  WritePermission int DEFAULT 1,
  UserID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZFileManager_FileFolderLink (
 ID int NOT NULL DEFAULT 0,
  FolderID int NOT NULL DEFAULT 0,
  FileID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZFileManager_FilePageViewLink (
  ID int NOT NULL DEFAULT 0,
  PageViewID int NOT NULL DEFAULT 0,
  FileID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZFileManager_FolderPermission (
  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  UploadPermission int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZFileManager_Folder (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Description text DEFAULT NULL,
  ParentID int NOT NULL DEFAULT 0,
  ReadPermission int DEFAULT 1,
  WritePermission int DEFAULT 1,
  SectionID int DEFAULT 1,
  UserID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZFileManager_FilePermission (

  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  UploadPermission int DEFAULT 0,
  PRIMARY KEY (ID)
);