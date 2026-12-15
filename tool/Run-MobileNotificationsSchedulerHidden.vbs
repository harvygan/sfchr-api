Option Explicit

Dim fso, shell, toolDirectory, apiDirectory, phpExecutable, command

Set fso = CreateObject("Scripting.FileSystemObject")
Set shell = CreateObject("WScript.Shell")

' This launcher runs the existing Laravel scheduler without opening a PHP console.
toolDirectory = fso.GetParentFolderName(WScript.ScriptFullName)
apiDirectory = fso.GetParentFolderName(toolDirectory)
phpExecutable = "C:\php\php.exe"

If Not fso.FileExists(phpExecutable) Then
    Err.Raise vbObjectError + 1000, "SFCHR notification scheduler", _
        "PHP was not found at " & phpExecutable
End If

shell.CurrentDirectory = apiDirectory
command = Chr(34) & phpExecutable & Chr(34) & _
    " artisan schedule:run --no-interaction"

' Window style 0 keeps PHP hidden; wait for it so Task Scheduler retains its
' existing IgnoreNew overlap protection and execution lifetime.
shell.Run command, 0, True
