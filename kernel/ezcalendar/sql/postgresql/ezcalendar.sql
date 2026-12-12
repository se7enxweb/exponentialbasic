CREATE TABLE eZCalendar_Appointment (
  ID int NOT NULL DEFAULT 0,
  UserID int NOT NULL DEFAULT 0,
  Date int DEFAULT NULL,
  Duration int DEFAULT NULL,
  AllDay int DEFAULT NULL,
  AppointmentTypeID int NOT NULL DEFAULT 0,
  EMailNotice int DEFAULT 0,
  IsPrivate int DEFAULT NULL,
  Name varchar(200) DEFAULT NULL,
  Description text DEFAULT NULL,
  Priority int NOT NULL DEFAULT 1,
  PRIMARY KEY (ID)
);

CREATE TABLE eZCalendar_AppointmentType (
  ID int NOT NULL DEFAULT 0,
  ParentID int NOT NULL DEFAULT 0,
  Description varchar(200) DEFAULT NULL,
  Name varchar(200) DEFAULT NULL,
  ExcludeFromSearch int DEFAULT NULL,
  PRIMARY KEY (ID)
);