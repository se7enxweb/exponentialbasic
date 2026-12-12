CREATE TABLE eZImageCatalogue_Category (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Description text DEFAULT NULL,
  ParentID int DEFAULT NULL,
  UserID int DEFAULT NULL,
  WritePermission int DEFAULT 1,
  ReadPermission int DEFAULT 1,
  SectionID int DEFAULT 1,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_CategoryPermission (
  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  UploadPermission int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_Image (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Caption text DEFAULT NULL,
  Description text DEFAULT NULL,
  PhotographerID int DEFAULT NULL,
  Created int DEFAULT NULL,
  FileName varchar(100) DEFAULT NULL,
  OriginalFileName varchar(100) DEFAULT NULL,
  ReadPermission int DEFAULT 1,
  WritePermission int DEFAULT 1,
  UserID int DEFAULT NULL,
  Keywords varchar(255) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_ImageCategoryDefinition (
  ID int NOT NULL DEFAULT 0,
  ImageID int DEFAULT NULL,
  CategoryID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_ImageCategoryLink (
  ID int NOT NULL DEFAULT 0,
  CategoryID int DEFAULT NULL,
  ImageID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_ImageForumLink (
  ID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  ForumID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_ImageMap (
  ID int NOT NULL DEFAULT 0,
  ImageID int DEFAULT NULL,
  Link varchar(50) NOT NULL DEFAULT '',
  AltText text DEFAULT NULL,
  Shape int NOT NULL DEFAULT 0,
  StartPosX int NOT NULL DEFAULT 0,
  StartPosY int NOT NULL DEFAULT 0,
  EndPosX int NOT NULL DEFAULT 0,
  EndPosY int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_ImagePermission (
  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_ImageVariation (
  ID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  VariationGroupID int NOT NULL DEFAULT 0,
  ImagePath varchar(100) DEFAULT NULL,
  Width int DEFAULT NULL,
  Height int DEFAULT NULL,
  Modification varchar(20) NOT NULL DEFAULT '',
  PRIMARY KEY (ID)
);

CREATE TABLE eZImageCatalogue_ImageVariationGroup (
  ID int NOT NULL DEFAULT 0,
  Width int DEFAULT NULL,
  Height int DEFAULT NULL,
  PRIMARY KEY (ID)
);


CREATE INDEX ImageCatalogue_ImageVariationGroup_VariationGroupID ON  eZImageCatalogue_ImageVariation  (VariationGroupID);
CREATE INDEX ImageCatalogue_ImageVariationGroup_ImageID  ON  eZImageCatalogue_ImageVariation  (ImageID);
CREATE INDEX ImageCatalogue_ImageVariationGroup_ModificationID ON  eZImageCatalogue_ImageVariation  (Modification);
CREATE INDEX eZImageCatalogue_Image_OriginalFileName ON eZImageCatalogue_Image(OriginalFileName);
CREATE INDEX eZImageCatalogue_ImagePermission_GroupID ON eZImageCatalogue_ImagePermission(GroupID);
CREATE INDEX eZImageCatalogue_ImagePermission_ObjectID ON eZImageCatalogue_ImagePermission(ObjectID);
CREATE INDEX eZImageCatalogue_ImagePermission_ReadPermission ON eZImageCatalogue_ImagePermission(ReadPermission);
CREATE INDEX eZImageCatalogue_CategoryPermission_GroupID ON eZImageCatalogue_CategoryPermission(GroupID);
CREATE INDEX eZImageCatalogue_CategoryPermission_ObjectID ON eZImageCatalogue_CategoryPermission(ObjectID);
CREATE INDEX eZImageCatalogue_CategoryPermission_ReadPermission ON eZImageCatalogue_CategoryPermission(ReadPermission);

