package `in`.vertexexam.app.ui

import `in`.vertexexam.app.R
import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.*
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

// UI-01 deliberately changes presentation only. Auth APIs, VM, tokens, routes and server validation stay native.
internal val ui01Blue:Color @Composable get()=MaterialTheme.colorScheme.primary
internal val ui01Navy:Color @Composable get()=MaterialTheme.colorScheme.onSurface
internal val ui01Muted:Color @Composable get()=MaterialTheme.colorScheme.onSurfaceVariant
internal val ui01Border:Color @Composable get()=MaterialTheme.colorScheme.outlineVariant
internal val ui01Gradient:Brush @Composable get()=Brush.horizontalGradient(
    listOf(MaterialTheme.colorScheme.primary,MaterialTheme.colorScheme.primaryContainer))

/** Shared contrast-safe input colors for every non-player form field. */
@Composable
internal fun vertexOutlinedFieldColors(): TextFieldColors {
    val scheme=MaterialTheme.colorScheme
    return OutlinedTextFieldDefaults.colors(
        focusedTextColor=scheme.onSurface,
        unfocusedTextColor=scheme.onSurface,
        disabledTextColor=scheme.onSurface.copy(alpha=.55f),
        errorTextColor=scheme.onSurface,
        cursorColor=scheme.primary,
        errorCursorColor=scheme.error,
        focusedLabelColor=scheme.primary,
        unfocusedLabelColor=scheme.onSurfaceVariant,
        errorLabelColor=scheme.error,
        focusedPlaceholderColor=scheme.onSurfaceVariant,
        unfocusedPlaceholderColor=scheme.onSurfaceVariant,
        focusedLeadingIconColor=scheme.primary,
        unfocusedLeadingIconColor=scheme.onSurfaceVariant,
        errorLeadingIconColor=scheme.error,
        focusedBorderColor=scheme.primary,
        unfocusedBorderColor=scheme.outline,
        errorBorderColor=scheme.error,
        focusedContainerColor=scheme.surface,
        unfocusedContainerColor=scheme.surface,
        disabledContainerColor=scheme.surfaceVariant.copy(alpha=.45f),
        errorContainerColor=scheme.surface
    )
}

@Composable
internal fun UI01Scaffold(content:@Composable ColumnScope.()->Unit) {
    Box(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.background)) {
        BoxWithConstraints(Modifier.fillMaxSize()) {
            val outerPad = if(maxWidth<355.dp) 14.dp else 20.dp
            Column(
                Modifier.widthIn(max=610.dp).fillMaxWidth().align(Alignment.TopCenter)
                    .verticalScroll(rememberScrollState()).imePadding()
                    .padding(horizontal=outerPad,vertical=12.dp),
                verticalArrangement=Arrangement.spacedBy(16.dp), content=content
            )
        }
    }
}

@Composable
internal fun UI01BrandHeader(onBack:(()->Unit)?=null, showLanguage:Boolean=false,locale:String="en",onLanguage:(String)->Unit={}) {
    Row(Modifier.fillMaxWidth().heightIn(min=58.dp),verticalAlignment=Alignment.CenterVertically,
        horizontalArrangement=Arrangement.spacedBy(6.dp)) {
        if(onBack!=null) {
            Surface(shape=CircleShape,color=Color(0xFFECF4FF)) {
                IconButton(onClick=onBack,modifier=Modifier.size(40.dp)) {
                    Icon(Icons.AutoMirrored.Filled.ArrowBack,L("Back"),tint=ui01Navy)
                }
            }
        }
        Row(Modifier.weight(1f).height(54.dp),verticalAlignment=Alignment.CenterVertically,
            horizontalArrangement=if(onBack==null) Arrangement.Start else Arrangement.Center) {
            Image(painterResource(R.drawable.vertex_brand_symbol),"Official Vertex Exam logo",
                Modifier.size(52.dp),contentScale=ContentScale.Fit)
            Spacer(Modifier.width(8.dp))
            Text("Vertex Exam",color=ui01Navy,fontSize=25.sp,fontWeight=FontWeight.ExtraBold,
                maxLines=1,overflow=TextOverflow.Ellipsis)
        }
        if(showLanguage) {
            var expanded by remember { mutableStateOf(false) }
            Box {
                OutlinedButton(onClick={expanded=true},contentPadding=PaddingValues(horizontal=10.dp,vertical=4.dp),
                    shape=RoundedCornerShape(24.dp)) {
                    Text(if(locale=="hi") "हिन्दी" else "English",color=ui01Navy,style=MaterialTheme.typography.labelMedium)
                    Icon(Icons.Default.KeyboardArrowDown,null,Modifier.size(17.dp),tint=ui01Navy)
                }
                DropdownMenu(expanded=expanded,onDismissRequest={expanded=false}) {
                    DropdownMenuItem(text={Text("English")},onClick={onLanguage("en");expanded=false})
                    DropdownMenuItem(text={Text("हिन्दी")},onClick={onLanguage("hi");expanded=false})
                }
            }
        }
    }
}

@Composable
internal fun UI01Heading(first:String,accent:String,description:String,modifier:Modifier=Modifier) {
    Column(modifier,verticalArrangement=Arrangement.spacedBy(8.dp)) {
        Text(first,color=ui01Navy,fontWeight=FontWeight.ExtraBold,fontSize=28.sp,lineHeight=31.sp)
        Text(accent,color=ui01Blue,fontWeight=FontWeight.ExtraBold,fontSize=30.sp,lineHeight=33.sp)
        Text(description,color=ui01Muted,style=MaterialTheme.typography.bodyMedium,lineHeight=21.sp)
    }
}

@Composable
internal fun UI01Card(modifier:Modifier=Modifier,content:@Composable ColumnScope.()->Unit) {
    Card(modifier.fillMaxWidth(),shape=RoundedCornerShape(24.dp),
        colors=CardDefaults.cardColors(containerColor=MaterialTheme.colorScheme.surface),
        border=BorderStroke(1.dp,MaterialTheme.colorScheme.outlineVariant),
        elevation=CardDefaults.cardElevation(defaultElevation=3.dp)) {
        Column(Modifier.fillMaxWidth().padding(18.dp),verticalArrangement=Arrangement.spacedBy(13.dp),content=content)
    }
}

@Composable
internal fun UI01Action(label:String,enabled:Boolean=true,modifier:Modifier=Modifier,onClick:()->Unit) {
    Row(modifier.fillMaxWidth().heightIn(min=52.dp)
        .clip(RoundedCornerShape(13.dp))
        .background(if(enabled) ui01Gradient else Brush.horizontalGradient(listOf(Color(0xFFABB8C9),Color(0xFFABB8C9))))
        .clickable(enabled=enabled,role=Role.Button,onClick=onClick)
        .padding(horizontal=17.dp,vertical=12.dp),verticalAlignment=Alignment.CenterVertically) {
        Spacer(Modifier.width(20.dp))
        Text(label,Modifier.weight(1f),textAlign=TextAlign.Center,color=Color.White,
            fontWeight=FontWeight.Bold,style=MaterialTheme.typography.titleMedium)
        Icon(Icons.AutoMirrored.Filled.ArrowForward,"Continue",tint=Color.White,modifier=Modifier.size(20.dp))
    }
}

@Composable
internal fun UI01OutlineAction(label:String,enabled:Boolean=true,modifier:Modifier=Modifier,onClick:()->Unit) {
    OutlinedButton(onClick=onClick,enabled=enabled,
        modifier=modifier.fillMaxWidth().heightIn(min=50.dp),
        shape=RoundedCornerShape(13.dp),border=BorderStroke(1.dp,ui01Border),
         colors=ButtonDefaults.outlinedButtonColors(containerColor=MaterialTheme.colorScheme.surface)) {
        Text(label,color=if(enabled)ui01Blue else ui01Muted,fontWeight=FontWeight.SemiBold)
    }
}

@Composable
internal fun UI01Field(label:String,value:String,onChange:(String)->Unit,icon:ImageVector,
    placeholder:String=label, secret:Boolean=false,keyboard:KeyboardType=KeyboardType.Text,
    supporting:String?=null,error:Boolean=false) {
    var visible by remember { mutableStateOf(false) }
    Column(verticalArrangement=Arrangement.spacedBy(6.dp)) {
        Text(label,color=ui01Navy,fontWeight=FontWeight.SemiBold,style=MaterialTheme.typography.labelLarge)
        OutlinedTextField(value=value,onValueChange=onChange,singleLine=true,
            placeholder={Text(placeholder,color=ui01Muted,style=MaterialTheme.typography.bodyMedium)},
            leadingIcon={Icon(icon,null,tint=MaterialTheme.colorScheme.onSurfaceVariant,modifier=Modifier.size(20.dp))},
            trailingIcon=if(secret){{IconButton(onClick={visible=!visible}) {
                Icon(if(visible)Icons.Default.VisibilityOff else Icons.Default.Visibility,
                     if(visible)"Hide password" else "Show password",tint=MaterialTheme.colorScheme.onSurfaceVariant)
            }}} else null,
            visualTransformation=if(secret && !visible) PasswordVisualTransformation() else VisualTransformation.None,
            keyboardOptions=KeyboardOptions(keyboardType=if(secret)KeyboardType.Password else keyboard),
            isError=error,shape=RoundedCornerShape(12.dp),modifier=Modifier.fillMaxWidth(),
             colors=vertexOutlinedFieldColors())
        if(supporting!=null)Text(supporting,color=if(error)Color(0xFFBA3535) else ui01Muted,
            style=MaterialTheme.typography.bodySmall)
    }
}

@Composable
internal fun UI01Progress(steps:List<String>,current:Int) {
    Row(Modifier.fillMaxWidth(),verticalAlignment=Alignment.Top,horizontalArrangement=Arrangement.Center) {
        steps.forEachIndexed {index,label ->
            Column(Modifier.weight(1f),horizontalAlignment=Alignment.CenterHorizontally,verticalArrangement=Arrangement.spacedBy(5.dp)) {
                Box(Modifier.size(27.dp).background(if(index<=current)ui01Blue else Color(0xFFEAF1FF),CircleShape)
                    .border(1.dp,if(index<=current)ui01Blue else ui01Border,CircleShape),contentAlignment=Alignment.Center) {
                    if(index<current)Icon(Icons.Default.Check,null,Modifier.size(17.dp),tint=Color.White)
                    else Text("${index+1}",color=if(index<=current)Color.White else ui01Muted,
                        style=MaterialTheme.typography.labelMedium,fontWeight=FontWeight.Bold)
                }
                Text(label,color=if(index<=current)ui01Blue else ui01Muted,
                    style=MaterialTheme.typography.labelSmall,textAlign=TextAlign.Center,maxLines=2,
                    overflow=TextOverflow.Ellipsis)
            }
        }
    }
}

@Composable
internal fun UI01SecurityNote(title:String,detail:String) {
    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(17.dp))
        .background(Color(0xFFEDF5FF)).padding(14.dp),verticalAlignment=Alignment.CenterVertically,
        horizontalArrangement=Arrangement.spacedBy(12.dp)) {
        Icon(Icons.Default.VerifiedUser,null,Modifier.size(28.dp),tint=Color(0xFF0AA774))
        Column(Modifier.weight(1f)) {
            Text(title,color=ui01Navy,fontWeight=FontWeight.Bold,style=MaterialTheme.typography.labelLarge)
            Text(detail,color=ui01Muted,style=MaterialTheme.typography.bodySmall)
        }
    }
}

@Composable
internal fun UI01Footer(message:String="Join thousands of aspirants who trust VertexExam") {
    Text(message,Modifier.fillMaxWidth().padding(vertical=10.dp),textAlign=TextAlign.Center,
        color=ui01Muted,style=MaterialTheme.typography.bodySmall)
    Box(Modifier.fillMaxWidth().height(24.dp).clip(RoundedCornerShape(topStart=48.dp,topEnd=96.dp))
        .background(Brush.horizontalGradient(listOf(Color(0xFFCAE0FF),Color(0xFFEAF3FF),Color(0xFFBBD8FF)))))
}

@Composable
internal fun UI01Illustration(drawable:Int,description:String,modifier:Modifier=Modifier) {
    Image(painterResource(drawable),description,modifier,contentScale=ContentScale.Fit)
}
