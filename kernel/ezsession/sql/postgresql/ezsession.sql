CREATE TABLE eZSession_Preferences (
  ID int NOT NULL DEFAULT 0,
  UserID int NOT NULL DEFAULT 0,
  Name char(50) DEFAULT NULL,
  Value char(255) DEFAULT NULL,
  GroupName char(50) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZSession_Session (
  ID int NOT NULL DEFAULT 0,
  Hash char(33) NOT NULL DEFAULT '',
  Created int NOT NULL DEFAULT 0,
  LastAccessed int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZSession_SessionVariable (
  ID int NOT NULL DEFAULT 0,
  SessionID int NOT NULL DEFAULT 0,
  Name varchar(25) NOT NULL DEFAULT '',
  Value text NOT NULL DEFAULT '',
  GroupName varchar(50) NOT NULL DEFAULT '',
  PRIMARY KEY (ID)
);


CREATE INDEX Session_Hash  ON eZSession_Session (Hash);
CREATE INDEX Session_Created  ON eZSession_Session (Created);
CREATE INDEX Session_LastAccessed  ON eZSession_Session (LastAccessed);

CREATE INDEX Session_VariableName  ON eZSession_SessionVariable (Name);
CREATE INDEX Session_VariableGroupName  ON eZSession_SessionVariable (GroupName);
CREATE INDEX Session_VariableSessionID  ON eZSession_SessionVariable (SessionID);


