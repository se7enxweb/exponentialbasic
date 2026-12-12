CREATE TABLE eZLink_Attribute (
  ID int NOT NULL DEFAULT 0,
  TypeID int DEFAULT NULL,
  Name varchar(150) DEFAULT NULL,
  Created int DEFAULT NULL,
  Placement int DEFAULT 0,
  Unit varchar(8) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_AttributeValue (
  ID int NOT NULL DEFAULT 0,
  LinkID int DEFAULT NULL,
  AttributeID int DEFAULT NULL,
  Value char(200) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_Category (
  ID int NOT NULL DEFAULT 0,
  Parent int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  ImageID int NOT NULL DEFAULT 0,
  Description varchar(200) DEFAULT NULL,
  SectionID int DEFAULT 1,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_Hit (
  ID int NOT NULL DEFAULT 0,
  Link int DEFAULT NULL,
  Time int NOT NULL DEFAULT 0,
  RemoteIP varchar(15) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_Link (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Description text DEFAULT NULL,
  KeyWords text DEFAULT NULL,
  Modified int NOT NULL DEFAULT 0,
  Accepted int DEFAULT NULL,
  Created int DEFAULT NULL,
  Url text DEFAULT NULL,
  ImageID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_LinkCategoryDefinition (
  ID int NOT NULL DEFAULT 0,
  LinkID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_LinkCategoryLink (
  ID int NOT NULL DEFAULT 0,
  LinkID int NOT NULL DEFAULT 0,
  CategoryID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_LinkGroup (
  ID int NOT NULL DEFAULT 0,
  Parent int DEFAULT 0,
  Title varchar(100) DEFAULT NULL,
  ImageID int DEFAULT NULL,
  Description text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_Type (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZLink_TypeLink (
  ID int NOT NULL DEFAULT 0,
  LinkID int DEFAULT NULL,
  TypeID int DEFAULT NULL,
  PRIMARY KEY (ID)
);
