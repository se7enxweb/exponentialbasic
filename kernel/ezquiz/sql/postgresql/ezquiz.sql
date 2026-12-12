CREATE TABLE eZQuiz_AllTimeScore (
  ID int NOT NULL,
  UserID int DEFAULT 0,
  TotalScore int DEFAULT 0,
  GamesPlayed int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZQuiz_Alternative (
  ID int NOT NULL DEFAULT 0,
  QuestionID int DEFAULT 0,
  Name char(100) DEFAULT NULL,
  IsCorrect int DEFAULT 0,
  PRIMARY KEY (ID)
);

INSERT INTO eZQuiz_Alternative VALUES (1,1,'',0);
INSERT INTO eZQuiz_Alternative VALUES (2,2,'test 1',1);
INSERT INTO eZQuiz_Alternative VALUES (3,2,'test 2',0);

CREATE TABLE eZQuiz_Answer (
  ID int NOT NULL,
  UserID int DEFAULT 0,
  AlternativeID int DEFAULT 0,
  PRIMARY KEY (ID)
);

CREATE TABLE eZQuiz_Game (
  ID int NOT NULL,
  Name varchar(30) DEFAULT NULL,
  Description text DEFAULT NULL,
  StartDate int DEFAULT NULL,
  StopDate int DEFAULT NULL,
  PRIMARY KEY (ID)
);

INSERT INTO eZQuiz_Game VALUES (1,'test','wegwegweg',CAST(EXTRACT(EPOCH FROM TIMESTAMP '2001-12-12') AS int),null);

CREATE TABLE eZQuiz_Question (
  ID int NOT NULL,
  Name char(100) DEFAULT NULL,
  GameID int DEFAULT 0,
  Placement int DEFAULT 0,
  Score int DEFAULT 0,
  PRIMARY KEY (ID)
);

INSERT INTO eZQuiz_Question VALUES (1,'hei for you',1,0,0);
INSERT INTO eZQuiz_Question VALUES (2,'',1,1,0);

CREATE TABLE eZQuiz_Score (
  ID int NOT NULL,
  GameID int DEFAULT 0,
  UserID int DEFAULT 0,
  TotalScore int DEFAULT 0,
  LastQuestion int DEFAULT 0,
  FinishedGame int DEFAULT 1,
  PRIMARY KEY (ID)
);


