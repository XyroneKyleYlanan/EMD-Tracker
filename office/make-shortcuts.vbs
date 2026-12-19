' Makes the "EMD Tracker" icon on the desktop, and a shortcut in the Startup
' folder so EMD Tracker starts with Windows. "Setup EMD Tracker.bat" runs this.
Option Explicit

Dim shell, fso, here
Set shell = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")
here = fso.GetParentFolderName(WScript.ScriptFullName)

MakeShortcut shell.SpecialFolders("Desktop") & "\EMD Tracker.lnk", ""
MakeShortcut shell.SpecialFolders("Startup") & "\EMD Tracker.lnk", " /startup"

Sub MakeShortcut(path, extra)
  Dim link
  Set link = shell.CreateShortcut(path)
  link.TargetPath = shell.ExpandEnvironmentStrings("%WINDIR%\System32\wscript.exe")
  link.Arguments = """" & here & "\EMD Tracker.vbs""" & extra
  link.WorkingDirectory = here
  link.IconLocation = here & "\emd-tracker.ico,0"
  link.Description = "Open EMD Tracker"
  link.Save
  WScript.Echo "  Made: " & path
End Sub
