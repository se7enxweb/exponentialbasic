CREATE TABLE eZModule_LinkModuleType (
 ID int NOT NULL DEFAULT 0,
  Module varchar(40) NOT NULL DEFAULT '',
  Type varchar(40) NOT NULL DEFAULT '',
  PRIMARY KEY (ID,Module,Type)
);

