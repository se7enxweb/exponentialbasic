CREATE TABLE eZURLTranslator_URL (
  ID int NOT NULL DEFAULT 0,
  Source varchar(200) DEFAULT NULL,
  Dest varchar(200) DEFAULT NULL,
  Created int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);
