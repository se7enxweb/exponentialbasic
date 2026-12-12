CREATE TABLE eZPoll_MainPoll (
   ID int NOT NULL DEFAULT 0,
  PollID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZPoll_Poll (
  ID int NOT NULL DEFAULT 0,
  Name varchar(100) DEFAULT NULL,
  Description text DEFAULT NULL,
  Anonymous int NOT NULL DEFAULT 0,
  IsEnabled int NOT NULL DEFAULT 0,
  IsClosed int NOT NULL DEFAULT 0,
  ShowResult int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZPoll_PollChoice (
  ID int NOT NULL DEFAULT 0,
  PollID int DEFAULT NULL,
  Name varchar(100) DEFAULT NULL,
  Offs int DEFAULT NULL,
  PRIMARY KEY (ID)
);

CREATE TABLE eZPoll_PollForumLink (
  ID int NOT NULL DEFAULT 0,
  PollID int NOT NULL DEFAULT 0,
  ForumID int NOT NULL DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZPoll_Vote (
  ID int NOT NULL DEFAULT 0,
  PollID int DEFAULT NULL,
  ChoiceID int DEFAULT NULL,
  VotingIP varchar(20) DEFAULT NULL,
  UserID int DEFAULT NULL,
  PRIMARY KEY (ID)
);

