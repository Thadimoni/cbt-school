#define MyAppName "CBT School"
#define MyAppVersion "1.0.0"
#define MyAppPublisher "CBT School"
#define MyAppURL "http://localhost/cbt_refactored/"

[Setup]
AppId={{8F3E5A7D-5B0D-4C1E-9F4A-7C6B2D8E9134}
AppName={#MyAppName}
AppVersion={#MyAppVersion}
AppPublisher={#MyAppPublisher}
AppPublisherURL={#MyAppURL}
DefaultDirName={autopf}\CBT School
DefaultGroupName=CBT School
OutputDir=C:\CBT-Build\installer\output
OutputBaseFilename=CBT-School-Setup
Compression=lzma2
SolidCompression=yes
ArchitecturesInstallIn64BitMode=x64compatible
PrivilegesRequired=admin
DisableProgramGroupPage=yes
WizardStyle=modern
Uninstallable=yes
UninstallLogging=yes

[Files]
Source: "C:\CBT-Build\stage\apache\*"; DestDir: "{app}\apache"; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "C:\CBT-Build\stage\php\*"; DestDir: "{app}\php"; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "C:\CBT-Build\stage\mariadb\*"; DestDir: "{app}\mariadb"; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "C:\CBT-Build\stage\app\cbt_refactored\*"; DestDir: "{app}\app\cbt_refactored"; Flags: recursesubdirs createallsubdirs ignoreversion
Source: "C:\CBT-Build\stage\installer-scripts\*"; DestDir: "{tmp}\cbt-installer"; Flags: recursesubdirs createallsubdirs deleteafterinstall

[UninstallRun]
Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -Command ""Get-NetFirewallRule -DisplayName 'CBT School Apache HTTP' -ErrorAction SilentlyContinue | Remove-NetFirewallRule -ErrorAction SilentlyContinue"""; Flags: runhidden waituntilterminated; RunOnceId: "RemoveCBTSchoolFirewall"
Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -Command ""$ErrorActionPreference='SilentlyContinue'; Stop-Service -Name 'CBTSchoolApache' -Force -ErrorAction SilentlyContinue; Start-Sleep -Seconds 3; & sc.exe delete 'CBTSchoolApache'; Stop-Service -Name 'CBTSchoolMariaDB' -Force -ErrorAction SilentlyContinue; Start-Sleep -Seconds 3; & sc.exe delete 'CBTSchoolMariaDB'"""; Flags: runhidden waituntilterminated; RunOnceId: "CleanupCBTSchoolServices"

[UninstallDelete]
Type: filesandordirs; Name: "{app}\apache"
Type: filesandordirs; Name: "{app}\mariadb"
Type: filesandordirs; Name: "{app}\php"
Type: filesandordirs; Name: "{app}\app"
Type: dirifempty; Name: "{app}"
[Icons]
Name: "{group}\CBT School"; Filename: "{sys}\cmd.exe"; Parameters: "/c start """" ""http://localhost/cbt_refactored/"""
Name: "{commondesktop}\CBT School"; Filename: "{sys}\cmd.exe"; Parameters: "/c start """" ""http://localhost/cbt_refactored/"""

[Code]

var
  AdminPage: TInputQueryWizardPage;
  DatabasePage: TInputQueryWizardPage;

procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
var
  DataPath: String;
  Answer: Integer;
begin
  if CurUninstallStep = usPostUninstall then
  begin
    DataPath := ExpandConstant('{app}\data');

    if DirExists(DataPath) then
    begin
      Answer := MsgBox(
        'Do you want to delete all school data, including the CBT database?' +
        Chr(13) + Chr(10) + Chr(13) + Chr(10) +
        'Choose NO to keep the school data for a future reinstall.' +
        Chr(13) + Chr(10) +
        'Choose YES to permanently delete it.',
        mbConfirmation,
        MB_YESNO or MB_DEFBUTTON2
      );

      if Answer = IDYES then
      begin
        Log('User chose to delete school data.');

        if DelTree(DataPath, True, True, True) then
          Log('School data deleted successfully.')
        else
          Log('Warning: school data could not be completely deleted.');
      end
      else
      begin
        Log('User chose to preserve school data.');
      end;
    end;
  end;
end;

function JsonEscape(const S: String): String;
begin
  Result := S;
  StringChangeEx(Result, '\', '\\', True);
  StringChangeEx(Result, '"', '\"', True);
  StringChangeEx(Result, #13, '\r', True);
  StringChangeEx(Result, #10, '\n', True);
  StringChangeEx(Result, #9, '\t', True);
end;

function WriteInstallerCredentials(): Boolean;
var
  RootPasswordFile: String;
  AdminConfigFile: String;
  AdminJson: String;
begin
  Result := False;

  RootPasswordFile := ExpandConstant('{tmp}\cbt-mariadb-root-password.txt');
  AdminConfigFile := ExpandConstant('{tmp}\cbt-admin-config.json');

  if not SaveStringToFile(
    RootPasswordFile,
    DatabasePage.Values[0],
    False
  ) then
  begin
    MsgBox(
      'Could not create the temporary MariaDB password file.',
      mbError,
      MB_OK
    );
    Exit;
  end;

  AdminJson :=
    '{' +
    Chr(13) + Chr(10) +
    '  "username": "' + JsonEscape(AdminPage.Values[0]) + '",' +
    Chr(13) + Chr(10) +
    '  "email": "' + JsonEscape(AdminPage.Values[1]) + '",' +
    Chr(13) + Chr(10) +
    '  "password": "' + JsonEscape(AdminPage.Values[2]) + '"' +
    Chr(13) + Chr(10) +
    '}';

  if not SaveStringToFile(
    AdminConfigFile,
    AdminJson,
    False
  ) then
  begin
    DeleteFile(RootPasswordFile);

    MsgBox(
      'Could not create the temporary administrator configuration file.',
      mbError,
      MB_OK
    );
    Exit;
  end;

  Result := True;
end;

procedure CleanupInstallerCredentials;
begin
  DeleteFile(
    ExpandConstant('{tmp}\cbt-mariadb-root-password.txt')
  );

  DeleteFile(
    ExpandConstant('{tmp}\cbt-admin-config.json')
  );
end;

procedure InitializeWizard;
begin
  AdminPage := CreateInputQueryPage(
    wpSelectDir,
    'School Administrator',
    'Create the first administrator account',
    'Enter the login details for the first school administrator.'
  );

  AdminPage.Add('Username:', False);
  AdminPage.Add('Email:', False);
  AdminPage.Add('Password:', True);
  AdminPage.Add('Confirm password:', True);

  DatabasePage := CreateInputQueryPage(
    AdminPage.ID,
    'Database Security',
    'Set the MariaDB administrator password',
    'This password protects the local MariaDB server. Keep it safe.'
  );

  DatabasePage.Add('MariaDB root password:', True);
  DatabasePage.Add('Confirm password:', True);
end;

function IsServiceInstalled(const ServiceName: String): Boolean;
var
  ResultCode: Integer;
begin
  Result := False;

  if Exec(
    ExpandConstant('{sys}\sc.exe'),
    'query "' + ServiceName + '"',
    '',
    SW_HIDE,
    ewWaitUntilTerminated,
    ResultCode
  ) then
  begin
    Result := ResultCode = 0;
  end;
end;

function IsPortListening(Port: Integer): Boolean;
var
  ResultCode: Integer;
  PowerShellExe: String;
  Parameters: String;
begin
  Result := False;

  PowerShellExe :=
    ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe');

  Parameters :=
    '-NoProfile -ExecutionPolicy Bypass -Command ' +
    '""$c = Get-NetTCPConnection -LocalPort ' +
    IntToStr(Port) +
    ' -State Listen -ErrorAction SilentlyContinue; ' +
    'exit [int]($c.Count -gt 0)""';

  if Exec(
    PowerShellExe,
    Parameters,
    '',
    SW_HIDE,
    ewWaitUntilTerminated,
    ResultCode
  ) then
  begin
    Result := ResultCode = 1;
  end;
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  Result := '';
  NeedsRestart := False;

  if IsServiceInstalled('CBTSchoolApache') then
  begin
    Result :=
      'A CBT School Apache service is already installed.' +
      Chr(13) + Chr(10) + Chr(13) + Chr(10) +
      'Please uninstall the existing CBT School installation before running this installer.';
    Exit;
  end;

  if IsServiceInstalled('CBTSchoolMariaDB') then
  begin
    Result :=
      'A CBT School MariaDB service is already installed.' +
      Chr(13) + Chr(10) + Chr(13) + Chr(10) +
      'Please uninstall the existing CBT School installation before running this installer.';
    Exit;
  end;

  if IsPortListening(80) then
  begin
    Result :=
      'Port 80 is already in use by another application.' +
      Chr(13) + Chr(10) + Chr(13) + Chr(10) +
      'Please stop the application using port 80 and run the CBT School installer again.';
    Exit;
  end;

  if IsPortListening(3307) then
  begin
    Result :=
      'Port 3307 is already in use by another application.' +
      Chr(13) + Chr(10) + Chr(13) + Chr(10) +
      'Please stop the application using port 3307 and run the CBT School installer again.';
    Exit;
  end;

  if DirExists(ExpandConstant('{app}\data\mysql')) then
  begin
    MsgBox(
      'Existing CBT School database data was detected.' +
      Chr(13) + Chr(10) + Chr(13) + Chr(10) +
      'The installer will preserve and reuse the existing school database.',
      mbInformation,
      MB_OK
    );
  end;
end;
function NextButtonClick(CurPageID: Integer): Boolean;
begin
  Result := True;

  if CurPageID = AdminPage.ID then
  begin
    if Trim(AdminPage.Values[0]) = '' then
    begin
      MsgBox(
        'Please enter an administrator username.',
        mbError,
        MB_OK
      );
      Result := False;
      Exit;
    end;

    if Trim(AdminPage.Values[1]) = '' then
    begin
      MsgBox(
        'Please enter an administrator email address.',
        mbError,
        MB_OK
      );
      Result := False;
      Exit;
    end;

    if Length(AdminPage.Values[2]) < 10 then
    begin
      MsgBox(
        'The administrator password must be at least 10 characters.',
        mbError,
        MB_OK
      );
      Result := False;
      Exit;
    end;

    if AdminPage.Values[2] <> AdminPage.Values[3] then
    begin
      MsgBox(
        'The administrator passwords do not match.',
        mbError,
        MB_OK
      );
      Result := False;
      Exit;
    end;
  end;

  if CurPageID = DatabasePage.ID then
  begin
    if Length(DatabasePage.Values[0]) < 12 then
    begin
      MsgBox(
        'The MariaDB root password must be at least 12 characters.',
        mbError,
        MB_OK
      );
      Result := False;
      Exit;
    end;

    if DatabasePage.Values[0] <> DatabasePage.Values[1] then
    begin
      MsgBox(
        'The MariaDB root passwords do not match.',
        mbError,
        MB_OK
      );
      Result := False;
      Exit;
    end;
  end;
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  ResultCode: Integer;
  PowerShellExe: String;
  Orchestrator: String;
  RootPasswordFile: String;
  AdminConfigFile: String;
  Parameters: String;
begin
  if CurStep = ssPostInstall then
  begin
    if not WriteInstallerCredentials then
      RaiseException('Unable to prepare installer credentials.');

    PowerShellExe :=
      ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe');

    Orchestrator :=
      ExpandConstant('{tmp}\cbt-installer\install-cbt.ps1');

    RootPasswordFile :=
      ExpandConstant('{tmp}\cbt-mariadb-root-password.txt');

    AdminConfigFile :=
      ExpandConstant('{tmp}\cbt-admin-config.json');

    Parameters :=
      '-NoProfile ' +
      '-ExecutionPolicy Bypass ' +
      '-File "' + Orchestrator + '" ' +
      '-InstallDir "' + ExpandConstant('{app}') + '" ' +
      '-AdminConfigFile "' + AdminConfigFile + '" ' +
      '-MariaDbPasswordFile "' + RootPasswordFile + '" ' +
      '-MariaDbPort 3307 ' +
      '-ApachePort 80';

    WizardForm.StatusLabel.Caption :=
      'Installing MariaDB, database, Apache and administrator account...';

    if not Exec(
      PowerShellExe,
      Parameters,
      '',
      SW_SHOW,
      ewWaitUntilTerminated,
      ResultCode
    ) then
    begin
      CleanupInstallerCredentials;

      MsgBox(
        'The CBT School installation could not be started.',
        mbError,
        MB_OK
      );

      RaiseException('Installer orchestration could not be started.');
    end;

    CleanupInstallerCredentials;

    if ResultCode <> 0 then
    begin
      MsgBox(
        'CBT School installation failed. Please review the installer log and try again.',
        mbError,
        MB_OK
      );

      RaiseException('CBT School installation failed.');
    end;

    WizardForm.StatusLabel.Caption :=
      'CBT School installation completed successfully.';
  end;
end;












