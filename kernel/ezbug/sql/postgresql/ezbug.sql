CREATE TABLE eZBug_Bug (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) DEFAULT NULL,
  Description text DEFAULT NULL,
  UserID int NOT NULL DEFAULT 0,
  Created int DEFAULT NULL,
  IsHandled int NOT NULL DEFAULT 0,
  PriorityID int NOT NULL DEFAULT 0,
  StatusID int NOT NULL DEFAULT 0,
  IsClosed int DEFAULT 0,
  Version varchar(150) DEFAULT '',
  UserEmail varchar(100) DEFAULT '',
  OwnerID int DEFAULT NULL,
  IsPrivate int DEFAULT 0,
  PRIMARY KEY (ID)
);

INSERT INTO eZBug_Bug VALUES (1,'Help!','It dosent work!',33,997357856,0,0,0,null,'','',null,'0');

CREATE TABLE eZBug_BugCategoryLink (
  ID int NOT NULL DEFAULT 0,
  CategoryID int DEFAULT NULL,
  BugID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

INSERT INTO eZBug_BugCategoryLink VALUES (1,2,1);

CREATE TABLE eZBug_BugFileLink (
  ID int NOT NULL DEFAULT 0,
  BugID int NOT NULL DEFAULT 0,
  FileID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBug_BugImageLink (
  ID int NOT NULL DEFAULT 0,
  BugID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZBug_BugModuleLink (
  ID int NOT NULL DEFAULT 0,
  ModuleID int DEFAULT NULL,
  BugID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

INSERT INTO eZBug_BugModuleLink VALUES (1,1,1);

CREATE TABLE eZBug_Category (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) DEFAULT NULL,
  Description text DEFAULT NULL,
  PRIMARY KEY (ID)
);

INSERT INTO eZBug_Category VALUES (1,'GUI','');
INSERT INTO eZBug_Category VALUES (2,'Feature request','');
INSERT INTO eZBug_Category VALUES (3,'Suggestion','');
INSERT INTO eZBug_Category VALUES (4,'Enhancement','');
INSERT INTO eZBug_Category VALUES (5,'Bug','');

CREATE TABLE eZBug_Log (
  ID int NOT NULL DEFAULT 0,
  BugID int NOT NULL DEFAULT 0,
  UserID int NOT NULL DEFAULT 0,
  Description text DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);


CREATE TABLE eZBug_Module (
  ID int NOT NULL DEFAULT 0,
  ParentID int DEFAULT NULL,
  Name varchar(150) DEFAULT NULL,
  Description text DEFAULT NULL,
  OwnerGroupID int DEFAULT 0,
  PRIMARY KEY (ID)
);

INSERT INTO eZBug_Module VALUES (1,0,'My program','', 1);

CREATE TABLE eZBug_Priority (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) NOT NULL DEFAULT '',
  Value int DEFAULT NULL,
  PRIMARY KEY (ID)
);

INSERT INTO eZBug_Priority VALUES (1,'High',NULL);
INSERT INTO eZBug_Priority VALUES (2,'Medium',NULL);
INSERT INTO eZBug_Priority VALUES (3,'Low',NULL);
INSERT INTO eZBug_Priority VALUES (4,'Critical',NULL);

CREATE TABLE eZBug_Status (
  ID int NOT NULL DEFAULT 0,
  Name varchar(150) NOT NULL DEFAULT '',
  PRIMARY KEY (ID)
);

INSERT INTO eZBug_Status VALUES (1,'Fixed');
INSERT INTO eZBug_Status VALUES (2,'Duplicate');
INSERT INTO eZBug_Status VALUES (3,'Invalid');
INSERT INTO eZBug_Status VALUES (4,'Will not fix');
INSERT INTO eZBug_Status VALUES (5,'Works here');
INSERT INTO eZBug_Status VALUES (6,'Future addition');


CREATE TABLE eZBug_ModulePermission (
  ID int NOT NULL DEFAULT 0,
  ObjectID int DEFAULT NULL,
  GroupID int DEFAULT NULL,
  ReadPermission int DEFAULT 0,
  WritePermission int DEFAULT 0,
  PRIMARY KEY (ID)
);