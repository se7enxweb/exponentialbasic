CREATE TABLE eZMessage_Message (
  ID int NOT NULL,
  FromUserID int NOT NULL DEFAULT 0,
  ToUserID int NOT NULL DEFAULT 0,
  Created int NOT NULL DEFAULT 0,
  IsRead int NOT NULL DEFAULT 0,
  TimeRead int NOT NULL DEFAULT 0,
  Subject varchar(255) NOT NULL DEFAULT '',
  Description text DEFAULT NULL,
  PRIMARY KEY (ID)
);

-- #
-- # add on for major update
-- #
-- ALTER TABLE eZMessage_Message ADD TimeRead int NOT NULL AFTER IsRead ;

CREATE TABLE eZMessage_MessageDefinition (
  ID int NOT NULL DEFAULT 0,
  MessageID int NOT NULL DEFAULT 0,
  ToUserID int NOT NULL DEFAULT 0,
  FromUserID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

