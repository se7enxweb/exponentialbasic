CREATE TABLE eZTodo_Category (
  ID int NOT NULL DEFAULT 0,
  Description text DEFAULT NULL,
  Name varchar(30) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTodo_Log (
  ID int NOT NULL DEFAULT 0,
  Log text DEFAULT NULL,
  Created int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTodo_Priority (
  ID int NOT NULL DEFAULT 0,
  Name varchar(30) DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTodo_Status (
 ID int NOT NULL DEFAULT 0,
  Name varchar(30) DEFAULT NULL,
  Description text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZTodo_Todo (
ID int NOT NULL DEFAULT 0,
  Category int DEFAULT NULL,
  Priority int DEFAULT NULL,
  Permission int DEFAULT 0,
  UserID int DEFAULT NULL,
  OwnerID int DEFAULT NULL,
  Name varchar(30) DEFAULT NULL,
  Date int DEFAULT NULL,
  Due int DEFAULT NULL,
  Description text DEFAULT NULL,
  Status int DEFAULT 0,
  IsPublic int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);


CREATE TABLE eZTodo_TodoLogLink (
  ID int NOT NULL,
  TodoID int DEFAULT NULL,
  LogID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

INSERT INTO eZTodo_Category VALUES (1,'','Work');    

INSERT INTO eZTodo_Status (Description, ID, Name) VALUES (NULL,1,'Done');
INSERT INTO eZTodo_Status (Description, ID, Name) VALUES (NULL,2,'Not Done');

INSERT INTO eZTodo_Priority (ID, Name) VALUES (1,'Low');
INSERT INTO eZTodo_Priority (ID, Name) VALUES (2,'Medium');
INSERT INTO eZTodo_Priority (ID, Name) VALUES (3,'High');


