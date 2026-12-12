CREATE TABLE eZContact_Company (
  ID int NOT NULL DEFAULT 0,
  CreatorID int NOT NULL DEFAULT 0,
  Name varchar(50) NOT NULL DEFAULT '',
  Comment text DEFAULT NULL,
  ContactType int NOT NULL DEFAULT 0,
  CompanyNo varchar(20) NOT NULL DEFAULT '',
  ContactID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZContact_CompanyAddressDict (
  CompanyID int NOT NULL DEFAULT 0,
  AddressID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID,AddressID)
);

CREATE TABLE eZContact_CompanyImageDefinition (
  CompanyID int NOT NULL DEFAULT 0,
  CompanyImageID int NOT NULL DEFAULT 0,
  LogoImageID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID)
);

CREATE TABLE eZContact_CompanyImageDict (
  CompanyID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID,ImageID)
);

CREATE TABLE eZContact_CompanyIndex (
  CompanyID int NOT NULL DEFAULT 0,
  Value varchar(255) NOT NULL DEFAULT '',
  Type int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID,Value)
);

CREATE TABLE eZContact_CompanyOnlineDict (
  CompanyID int NOT NULL DEFAULT 0,
  OnlineID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID,OnlineID)
);

CREATE TABLE eZContact_CompanyPersonDict (
  CompanyID int NOT NULL DEFAULT 0,
  PersonID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID,PersonID)
);

CREATE TABLE eZContact_CompanyPhoneDict (
  CompanyID int NOT NULL DEFAULT 0,
  PhoneID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID,PhoneID)
);

CREATE TABLE eZContact_CompanyProjectDict (
  CompanyID int NOT NULL DEFAULT 0,
  ProjectID int NOT NULL DEFAULT 0,
  PRIMARY KEY (CompanyID,ProjectID)
);

CREATE TABLE eZContact_CompanyType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(50) NOT NULL DEFAULT '',
  Description text DEFAULT NULL,
  ParentID int NOT NULL DEFAULT 0,
  ImageID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE INDEX CompanyType_ParentID ON eZContact_CompanyType (ParentID);
CREATE INDEX CompanyType_Name ON eZContact_CompanyType (Name);

CREATE TABLE eZContact_CompanyTypeDict (
  CompanyTypeID int NOT NULL,
  CompanyID int NOT NULL,
  PRIMARY KEY (CompanyTypeID,CompanyID)
);

CREATE TABLE eZContact_CompanyView (
  ID int NOT NULL DEFAULT 0,
  CompanyID int NOT NULL DEFAULT 0,
  Count int NOT NULL DEFAULT 0,
  Date int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID,CompanyID,Date)
);

CREATE TABLE eZContact_Consultation (
  ID int NOT NULL DEFAULT 0,
  ShortDesc varchar(100) NOT NULL DEFAULT '',
  Description text NOT NULL DEFAULT '',
  Date int DEFAULT NULL,
  StateID int NOT NULL DEFAULT 0,
  EmailNotifications varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (ID)
);

CREATE TABLE eZContact_ConsultationCompanyDict (
  ConsultationID int NOT NULL DEFAULT 0,
  CompanyID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ConsultationID,CompanyID)
);

CREATE TABLE eZContact_ConsultationCompanyUserDict (
  ConsultationID int NOT NULL DEFAULT 0,
  CompanyID int NOT NULL DEFAULT 0,
  UserID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ConsultationID,CompanyID,UserID)
);

CREATE TABLE eZContact_ConsultationGroupsDict (
  ConsultationID int NOT NULL DEFAULT 0,
  GroupID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ConsultationID,GroupID)
);

CREATE TABLE eZContact_ConsultationPersonUserDict (
  ConsultationID int NOT NULL DEFAULT 0,
  PersonID int NOT NULL DEFAULT 0,
  UserID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ConsultationID,PersonID,UserID)
);

CREATE TABLE eZContact_ConsultationType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(50) DEFAULT NULL,
  ListOrder int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZContact_ContactType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(50) NOT NULL DEFAULT '',
  Description text DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZContact_Person (
  ID int NOT NULL DEFAULT 0,
  FirstName varchar(50) DEFAULT NULL,
  LastName varchar(50) DEFAULT NULL,
  BirthDate int DEFAULT NULL,
  Comment text DEFAULT NULL,
  ContactTypeID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZContact_PersonAddressDict (
  PersonID int NOT NULL DEFAULT 0,
  AddressID int NOT NULL DEFAULT 0,
  PRIMARY KEY (PersonID,AddressID)
);

CREATE TABLE eZContact_PersonImageDefinition (
  PersonID int NOT NULL,
  PersonImageID int NOT NULL DEFAULT 0,
  LogoImageID int NOT NULL DEFAULT 0,
  PRIMARY KEY (PersonID)
);

CREATE TABLE eZContact_PersonIndex (
  PersonID int NOT NULL DEFAULT 0,
  Value varchar(255) NOT NULL DEFAULT '',
  Type int NOT NULL DEFAULT 0,
  PRIMARY KEY (PersonID,Value)
);

CREATE TABLE eZContact_PersonOnlineDict (
  PersonID int NOT NULL DEFAULT 0,
  OnlineID int NOT NULL DEFAULT 0,
  PRIMARY KEY (PersonID,OnlineID)
);

CREATE TABLE eZContact_PersonPhoneDict (
  PersonID int NOT NULL DEFAULT 0,
  PhoneID int NOT NULL DEFAULT 0,
  PRIMARY KEY (PersonID,PhoneID)
);

CREATE TABLE eZContact_PersonProjectDict (
  PersonID int NOT NULL DEFAULT 0,
  ProjectID int NOT NULL DEFAULT 0,
  PRIMARY KEY (PersonID,ProjectID)
);

CREATE TABLE eZContact_ProjectType (
  ID int NOT NULL DEFAULT 0,
  Name varchar(50) NOT NULL DEFAULT '',
  ListOrder int NOT NULL DEFAULT 0,
  ExpiryTime int NOT NULL DEFAULT 0,
  WarningTime int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZContact_UserCompanyDict (
 UserID int NOT NULL DEFAULT 0,
  CompanyID int NOT NULL DEFAULT 0,
  PRIMARY KEY (UserID,CompanyID),
  UNIQUE (CompanyID),
  UNIQUE (UserID)
);

CREATE TABLE eZContact_UserPersonDict (
  UserID int NOT NULL DEFAULT 0,
  PersonID int NOT NULL DEFAULT 0,
  PRIMARY KEY (UserID,PersonID),
  UNIQUE (PersonID),
  UNIQUE (UserID)
);

CREATE UNIQUE INDEX eZContactUserCompanyDictCompanyID ON eZContact_UserCompanyDict(CompanyID);
CREATE UNIQUE INDEX eZContactUserCompanyDictUserID ON eZContact_UserCompanyDict(UserID);

CREATE UNIQUE INDEX eZContactUserPersonDictPersonID ON eZContact_UserPersonDict(PersonID);
CREATE UNIQUE INDEX eZContactUserPersonDictUserID ON eZContact_UserPersonDict(UserID);

INSERT INTO eZContact_ConsultationType (ID, Name, ListOrder) VALUES ('1', 'Default Consultation Type #1', '0');

INSERT INTO eZContact_ProjectType (ID, Name, ListOrder, ExpiryTime, WarningTime) VALUES ('1', 'Default Project Type #1', '0', '0', '0');

