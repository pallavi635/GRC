// -----------------------------
// USER REGISTRATION
// -----------------------------

function registerUser(){

let name=document.getElementById("name").value;
let email=document.getElementById("email").value;
let password=document.getElementById("password").value;

let user={name,email,password};

localStorage.setItem("user",JSON.stringify(user));

alert("Registration Successful");

window.location="dashboard.html";

}


// -----------------------------
// LOGIN
// -----------------------------

function loginUser(){

let email=document.getElementById("loginEmail").value;
let password=document.getElementById("loginPassword").value;

let user=JSON.parse(localStorage.getItem("user"));

if(user && user.email===email && user.password===password){

alert("Login Successful");

window.location="dashboard.html";

}else{

alert("Invalid Login");

}

}


// -----------------------------
// GENERATE COMPLAINT ID
// -----------------------------

function generateID(){

return "CMP"+Math.floor(Math.random()*100000);

}


// -----------------------------
// SUBMIT COMPLAINT
// -----------------------------

function submitComplaint(){

let location=document.getElementById("location").value;
let issue=document.getElementById("issue").value;
let description=document.getElementById("description").value;

let file=document.getElementById("image").files[0];

let reader=new FileReader();

reader.onload=function(){

let complaint={

id:generateID(),
location:location,
issue:issue,
description:description,
image:reader.result,
status:"Pending"

};

let complaints=JSON.parse(localStorage.getItem("complaints"))||[];

complaints.push(complaint);

localStorage.setItem("complaints",JSON.stringify(complaints));

alert("Complaint Submitted. ID: "+complaint.id);

};

reader.readAsDataURL(file);

}


// -----------------------------
// DISPLAY COMPLAINTS
// -----------------------------

function loadComplaints(){

let list=document.getElementById("complaintList");

if(!list) return;

let complaints=JSON.parse(localStorage.getItem("complaints"))||[];

complaints.forEach(c=>{

let div=document.createElement("div");

div.className="complaint";

div.innerHTML=`

<h3>ID: ${c.id}</h3>
<p><b>Location:</b> ${c.location}</p>
<p><b>Issue:</b> ${c.issue}</p>
<p><b>Status:</b> ${c.status}</p>
<img src="${c.image}" width="200">

`;

list.appendChild(div);

});

}
// IMAGE PREVIEW

const imageInput = document.getElementById("image");

if(imageInput){

imageInput.addEventListener("change",function(){

let file = imageInput.files[0];

let reader = new FileReader();

reader.onload = function(){

let preview = document.getElementById("previewImage");

preview.src = reader.result;

preview.style.display = "block";

}

reader.readAsDataURL(file);

});

}
div.innerHTML = `

<h3>ID: ${c.id}</h3>
<p><b>Location:</b> ${c.location}</p>
<p><b>Issue:</b> ${c.issue}</p>
<p><b>Status:</b> ${c.status}</p>

<img src="${c.image}" width="200">

`;
