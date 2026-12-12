CREATE TABLE eZTip_Category (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) DEFAULT NULL,
  Description text DEFAULT NULL,
  ParentID int NOT NULL DEFAULT 0,
  SectionID text NOT NULL DEFAULT '',
  IsPublished int NOT NULL DEFAULT 0,
  LocationID int NOT NULL DEFAULT 0,
  ExcludeFromSearch int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTip_Click (
  ID int NOT NULL DEFAULT 0,
  TipID int DEFAULT NULL,
  PageViewID int DEFAULT NULL,
  ClickPrice numeric(10,2) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTip_Tip(
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) DEFAULT NULL,
  ImageID int DEFAULT NULL,
  URL varchar(200) DEFAULT NULL,
  Description text DEFAULT NULL,
  IsActive int NOT NULL DEFAULT 0,
  ViewPrice float DEFAULT 0,
  ClickPrice float DEFAULT 0,
  HTMLBanner text DEFAULT NULL,
  UseHTML int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTip_TipCategoryLink (
  ID int NOT NULL DEFAULT 0,
  CategoryID int DEFAULT NULL,
  TipID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTip_View (
  ID int NOT NULL DEFAULT 0,
  TipID int DEFAULT NULL,
  ViewCount int NOT NULL DEFAULT 0,
  ViewOffsetCount int NOT NULL DEFAULT 0,
  ViewPrice numeric(10,2) NOT NULL DEFAULT 0.00,
  Date int DEFAULT NULL,
  PRIMARY KEY (ID)
);

-- Data : Required to boot

INSERT INTO eZTip_Category VALUES(1, 'Tip #1', 'Tip #1 - Description Text', 0, 0, 0, 0, 0);
INSERT INTO eZTip_Category VALUES(2, 'Tip #2', 'Tip #2 - Even More Description Text', 0, 0, 0, 0, 0);


